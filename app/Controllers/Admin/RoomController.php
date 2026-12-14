<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\AuditLogModel;
use App\Models\FloorModel;
use App\Models\RoomModel;

class RoomController extends BaseController
{
    protected RoomModel $roomModel;
    protected FloorModel $floorModel;

    public function __construct()
    {
        $this->roomModel  = new RoomModel();
        $this->floorModel = new FloorModel();
    }

    public function index()
    {
        $rooms = $this->roomModel->orderBy('floor', 'asc')->orderBy('name', 'asc')->findAll();

        // Floors is the source of truth for "which floors exist" (an empty
        // floor with no rooms yet still needs to show up), unioned with any
        // room floor value in case a room was ever saved with a floor that
        // doesn't have its own floors row (defensive; shouldn't happen once
        // store()/update() below always upsert into floors too).
        $floors = array_values(array_unique(array_merge(
            $this->floorModel->names(),
            array_column($rooms, 'floor')
        )));
        sort($floors, SORT_NATURAL | SORT_FLAG_CASE);

        $activeFloor = $this->request->getGet('floor') ?: 'overview';

        $floorSummary = [];
        foreach ($floors as $floor) {
            $floorRooms = array_values(array_filter($rooms, fn ($r) => $r['floor'] === $floor));
            $floorSummary[$floor] = [
                'count' => count($floorRooms),
                'seats' => array_sum(array_column($floorRooms, 'capacity')),
            ];
        }

        $currentRooms = $activeFloor !== 'overview'
            ? array_values(array_filter($rooms, fn ($r) => $r['floor'] === $activeFloor))
            : [];

        return view('admin/rooms/index', [
            'pageTitle'    => 'Rooms',
            'activeAdmin'  => 'rooms',
            'rooms'        => $rooms,
            'floors'       => $floors,
            'floorSummary' => $floorSummary,
            'activeFloor'  => $activeFloor,
            'currentRooms' => $currentRooms,
        ]);
    }

    public function store()
    {
        $rules = [
            'name'     => 'required|max_length[100]',
            'capacity' => 'required|integer|greater_than[0]',
            'type'     => 'required|max_length[50]',
            'floor'    => 'required|max_length[30]',
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $floor = $this->request->getPost('floor');
        $this->ensureFloorExists($floor);

        $newValues = [
            'name'          => $this->request->getPost('name'),
            'capacity'      => (int) $this->request->getPost('capacity'),
            'type'          => $this->request->getPost('type'),
            'is_laboratory' => $this->request->getPost('is_laboratory') ? 1 : 0,
            'floor'         => $floor,
        ];

        $this->roomModel->insert($newValues);
        $insertId = db_connect()->insertID();

        (new AuditLogModel())->record(
            'room.created',
            'room',
            $insertId,
            null,
            $newValues,
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/rooms?floor=' . urlencode($floor))
            ->with('message', 'Room added successfully.');
    }

    /**
     * A standalone floor, with no room required — the actual "Add Floor"
     * action. `store()`/`update()` above also upsert into `floors` when a
     * new name is typed there, so both paths keep `floors` as the single
     * source of truth for which floors exist.
     */
    public function storeFloor()
    {
        $rules = ['name' => 'required|max_length[30]'];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $name = trim((string) $this->request->getPost('name'));

        if ($this->floorModel->where('name', $name)->first() !== null) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', ['name' => "Floor \"{$name}\" already exists."]);
        }

        $this->floorModel->insert(['name' => $name]);
        $insertId = db_connect()->insertID();

        (new AuditLogModel())->record(
            'floor.created',
            'floor',
            $insertId,
            null,
            ['name' => $name],
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/rooms?floor=' . urlencode($name))
            ->with('message', "Floor \"{$name}\" added — add its first room below.");
    }

    /**
     * Removes a floor that no longer has any rooms. A floor that still has
     * rooms is refused, so closing a floor is always a deliberate two-step
     * (move or delete its rooms, then the floor) instead of silently
     * orphaning rooms and the classes plotted in them.
     */
    public function deleteFloor()
    {
        $name  = trim((string) $this->request->getPost('name'));
        $floor = $this->floorModel->where('name', $name)->first();

        if ($floor === null) {
            return redirect()->to('/admin/rooms')->with('errors', ['name' => "Floor \"{$name}\" no longer exists."]);
        }

        $rooms = $this->roomModel->where('floor', $name)->countAllResults();

        if ($rooms > 0) {
            return redirect()
                ->to('/admin/rooms?floor=' . urlencode($name))
                ->with('errors', ['floor' => "\"{$name}\" still has {$rooms} room" . ($rooms === 1 ? '' : 's') . '. Delete or move them to another floor first, then delete the floor.']);
        }

        $this->floorModel->delete($floor['floor_id']);

        (new AuditLogModel())->record(
            'floor.deleted',
            'floor',
            $floor['floor_id'],
            ['name' => $name],
            null,
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()->to('/admin/rooms')->with('message', "Floor \"{$name}\" deleted.");
    }

    private function ensureFloorExists(string $name): void
    {
        if ($this->floorModel->where('name', $name)->first() === null) {
            $this->floorModel->insert(['name' => $name]);
        }
    }

    public function update($id)
    {
        $room = $this->roomModel->find($id);

        if (! $room) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $rules = [
            'name'     => 'required|max_length[100]',
            'capacity' => 'required|integer|greater_than[0]',
            'type'     => 'required|max_length[50]',
            'floor'    => 'required|max_length[30]',
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $floor = $this->request->getPost('floor');
        $this->ensureFloorExists($floor);

        $newValues = [
            'name'          => $this->request->getPost('name'),
            'capacity'      => (int) $this->request->getPost('capacity'),
            'type'          => $this->request->getPost('type'),
            'is_laboratory' => $this->request->getPost('is_laboratory') ? 1 : 0,
            'floor'         => $floor,
        ];

        $this->roomModel->update($id, $newValues);

        (new AuditLogModel())->record(
            'room.updated',
            'room',
            $id,
            $room,
            $newValues,
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/rooms?floor=' . urlencode($floor))
            ->with('message', 'Room updated successfully.');
    }

    /**
     * Refuses while any class is still plotted into this room — the same
     * "deliberate two-step" convention deleteFloor() already uses above,
     * rather than deleting through a room still in use and leaving
     * chairpersons to discover a "room no longer available" warning later.
     */
    public function delete($id)
    {
        $room = $this->roomModel->find($id);

        if (! $room) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $inUse = db_connect()->table('plotted_schedules')->where('room', $room['name'])->countAllResults();

        if ($inUse > 0) {
            return redirect()
                ->to('/admin/rooms?floor=' . urlencode($room['floor']))
                ->with('errors', ['room' => "{$room['name']} still has {$inUse} plotted class" . ($inUse === 1 ? '' : 'es') . '. Move or remove them from the schedule first, then delete the room.']);
        }

        $this->roomModel->delete($id);

        (new AuditLogModel())->record(
            'room.deleted',
            'room',
            $id,
            $room,
            null,
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/rooms?floor=' . urlencode($room['floor']))
            ->with('message', "{$room['name']} deleted.");
    }

    public function toggleStatus($id)
    {
        $room = $this->roomModel->find($id);

        if (! $room) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $newStatus = $room['is_active'] ? 0 : 1;
        $this->roomModel->update($id, ['is_active' => $newStatus]);

        (new AuditLogModel())->record(
            'room.status_changed',
            'room',
            $id,
            ['is_active' => (int) $room['is_active']],
            ['is_active' => $newStatus],
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->back()
            ->with('message', 'Room status updated.');
    }
}
