<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('manual_reference_sheets')) {
            return;
        }

        $boldCols = ['front1_bold', 'front2_bold', 'back1_bold', 'back2_bold'];
        $iconCols = ['front1_icons', 'front2_icons', 'back1_icons', 'back2_icons'];

        Schema::table('manual_reference_sheets', function (Blueprint $table) use ($boldCols, $iconCols) {
            $afterCol = 'back2_text';
            foreach (array_merge($boldCols, $iconCols) as $col) {
                if (!Schema::hasColumn('manual_reference_sheets', $col)) {
                    $table->json($col)->nullable()->after($afterCol);
                }
                $afterCol = $col;
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('manual_reference_sheets')) {
            return;
        }

        $cols = [
            'back2_icons', 'back1_icons', 'front2_icons', 'front1_icons',
            'back2_bold', 'back1_bold', 'front2_bold', 'front1_bold',
        ];

        Schema::table('manual_reference_sheets', function (Blueprint $table) use ($cols) {
            $toDrop = [];
            foreach ($cols as $col) {
                if (Schema::hasColumn('manual_reference_sheets', $col)) {
                    $toDrop[] = $col;
                }
            }
            if (!empty($toDrop)) {
                $table->dropColumn($toDrop);
            }
        });
    }
};
