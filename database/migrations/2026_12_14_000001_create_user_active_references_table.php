<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateUserActiveReferencesTable extends Migration
{
    /**
     * Pisahkan status acuan aktif per user agar katalog Master Reference
     * dapat dipakai bersama tanpa menimpa pilihan aktif user lain.
     */
    public function up()
    {
        Schema::create('user_active_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('active_set_key', 64)->index();
            $table->foreignId('reference_id')->nullable()->constrained('references')->onDelete('set null');
            $table->timestamps();

            $table->unique('user_id', 'user_active_references_user_unique');
        });

        // Backfill: setiap user yang sebelumnya punya references.active = true
        // dipindahkan ke tabel user_active_references memakai set key efektifnya.
        $activeUserIds = DB::table('references')
            ->where('active', true)
            ->select('user_id')
            ->distinct()
            ->pluck('user_id');

        $now = now();
        foreach ($activeUserIds as $uid) {
            $row = DB::table('references')
                ->where('user_id', $uid)
                ->where('active', true)
                ->orderByDesc('id')
                ->first(['id', 'session_key', 'template_set_key']);

            if (!$row) {
                continue;
            }

            $tset = trim((string) ($row->template_set_key ?? ''));
            $sk = trim((string) ($row->session_key ?? ''));
            $effectiveKey = $tset !== '' ? $tset : ($sk !== '' ? $sk : ('single-' . $row->id));
            $effectiveKey = substr($effectiveKey, 0, 64);

            DB::table('user_active_references')->updateOrInsert(
                ['user_id' => $uid],
                [
                    'active_set_key' => $effectiveKey,
                    'reference_id'   => $row->id,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ]
            );
        }
    }

    public function down()
    {
        Schema::dropIfExists('user_active_references');
    }
}
