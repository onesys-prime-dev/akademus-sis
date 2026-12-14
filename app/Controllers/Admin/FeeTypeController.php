<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\FinancePortal;
use App\Libraries\RegistrarPortal;
use App\Models\AuditLogModel;
use App\Models\FeeTypeModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * The dynamic fee catalog — add a fee once (name + category), it becomes
 * available to price per program on every program's rate sheet
 * (Admin\TuitionController::edit) immediately, no code change. Deactivating
 * a fee type here stops it being charged on the NEXT recompute for every
 * program, without deleting the historical assessment_items that already
 * reference it (fee_type_id is nullable there specifically for this).
 */
class FeeTypeController extends BaseController
{
    private function portal(): string
    {
        $segment = service('request')->getUri()->getSegment(1);

        return in_array($segment, ['registrar', 'finance'], true) ? $segment : 'admin';
    }

    private function baseUrl(): string
    {
        return '/' . $this->portal() . '/fee-types';
    }

    private function shell(): array
    {
        return match ($this->portal()) {
            'registrar' => RegistrarPortal::shell('fee-types'),
            'finance'   => FinancePortal::shell('fee-types'),
            default     => ['activeAdmin' => 'fee-types', 'basePath' => 'admin'],
        };
    }

    public function index()
    {
        $feeTypes = (new FeeTypeModel())->orderBy('category')->orderBy('sort_order')->orderBy('name')->findAll();

        return view('admin/fee_types/index', [
            'pageTitle' => 'Fee Types',
            'feeTypes'  => $feeTypes,
            'categories' => FeeTypeModel::CATEGORIES,
        ] + $this->shell());
    }

    public function store()
    {
        $rules = [
            'category'   => 'required|in_list[' . implode(',', FeeTypeModel::CATEGORIES) . ']',
            'code'       => 'required|max_length[30]|alpha_dash',
            'name'       => 'required|max_length[100]',
            'sort_order' => 'permit_empty|integer',
        ];

        if (! $this->validate($rules)) {
            return redirect()->to($this->baseUrl())->with('errors', $this->validator->getErrors());
        }

        $newValues = [
            'category'   => $this->request->getPost('category'),
            'code'       => strtoupper((string) $this->request->getPost('code')),
            'name'       => $this->request->getPost('name'),
            'sort_order' => (int) ($this->request->getPost('sort_order') ?: 0),
        ];

        (new FeeTypeModel())->insert($newValues);
        $insertId = db_connect()->insertID();

        (new AuditLogModel())->record(
            'fee_type.created',
            'fee_type',
            $insertId,
            null,
            $newValues,
            null,
            (int) auth()->id(),
            $this->portal()
        );

        return redirect()->to($this->baseUrl())->with('message', 'Fee type added.');
    }

    public function update(int $id)
    {
        $rules = [
            'category'   => 'required|in_list[' . implode(',', FeeTypeModel::CATEGORIES) . ']',
            'name'       => 'required|max_length[100]',
            'sort_order' => 'permit_empty|integer',
        ];

        if (! $this->validate($rules)) {
            return redirect()->to($this->baseUrl())->with('errors', $this->validator->getErrors());
        }

        $feeTypes = new FeeTypeModel();
        $feeType  = $feeTypes->find($id);

        if ($feeType === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $newValues = [
            'category'   => $this->request->getPost('category'),
            'name'       => $this->request->getPost('name'),
            'sort_order' => (int) ($this->request->getPost('sort_order') ?: 0),
        ];

        $feeTypes->update($id, $newValues);

        (new AuditLogModel())->record(
            'fee_type.updated',
            'fee_type',
            $id,
            ['category' => $feeType['category'], 'name' => $feeType['name'], 'sort_order' => $feeType['sort_order']],
            $newValues,
            null,
            (int) auth()->id(),
            $this->portal()
        );

        return redirect()->to($this->baseUrl())->with('message', 'Fee type updated.');
    }

    public function toggleActive(int $id)
    {
        $feeTypes = new FeeTypeModel();
        $feeType  = $feeTypes->find($id);

        if ($feeType === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $newStatus = $feeType['is_active'] ? 0 : 1;
        $feeTypes->update($id, ['is_active' => $newStatus]);

        (new AuditLogModel())->record(
            'fee_type.status_changed',
            'fee_type',
            $id,
            ['is_active' => (int) $feeType['is_active']],
            ['is_active' => $newStatus],
            null,
            (int) auth()->id(),
            $this->portal()
        );

        return redirect()->to($this->baseUrl())->with('message', $feeType['is_active'] ? 'Fee type deactivated.' : 'Fee type activated.');
    }
}
