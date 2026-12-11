<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Institution-uploaded branding images (currently just the favicon), kept
 * as blobs in the database — same reasoning as users.photo_blob (see
 * StorePhotosAsBlob): survives redeploys and needs no writable public
 * directory on the server. One row per asset_key; no row means "use the
 * bundled Akademus default" (see App\Libraries\Branding).
 */
class CreateBrandingAssets extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'auto_increment' => true,
            ],
            'asset_key' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'mime' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'data' => [
                'type' => 'MEDIUMBLOB',
            ],
            'original_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'updated_by' => [
                'type' => 'INT',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('asset_key');
        $this->forge->createTable('branding_assets');
    }

    public function down()
    {
        $this->forge->dropTable('branding_assets');
    }
}
