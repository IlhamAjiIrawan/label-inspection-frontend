<?php

namespace Tests\Unit;

use App\Models\CheckingSession;
use App\Models\CheckOcrResult;
use App\Models\Reference;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MultiSheetSchemaTest extends TestCase
{
    use DatabaseTransactions;

    private function createTestUser(): User
    {
        return User::create([
            'name'      => 'MultiSheet Tester',
            'username'  => 'ms_' . uniqid(),
            'email'     => 'ms_' . uniqid() . '@example.com',
            'nik'       => str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
            'role'      => 'operator',
            'is_active' => true,
            'password'  => bcrypt('secret'),
        ]);
    }

    public function test_reference_defaults_and_for_set_scope()
    {
        $user = $this->createTestUser();

        // 1. Template lama (1 lembar, template_set_key null -> fallback ke session_key)
        $legacyRef = Reference::create([
            'user_id'         => $user->id,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'image_path'      => 'reference/test/legacy-front.png',
            'filename'        => 'legacy-front.png',
            'session_key'     => 'legacy-sess-1',
            'side'            => 'front',
            'resolution_w'    => 1920,
            'resolution_h'    => 1080,
            'filesize'        => 1024,
        ])->fresh();

        $this->assertEquals(1, $legacyRef->sheet_no);
        $this->assertEquals(1, $legacyRef->sheet_count);
        $this->assertNull($legacyRef->template_set_key);
        $this->assertEquals('legacy-sess-1', $legacyRef->effectiveSetKey());
        $this->assertCount(1, Reference::forSet('legacy-sess-1')->get());

        // 2. Template multi-lembar (2 lembar diikat template_set_key)
        $setKey = 'SET-REF-' . uniqid();
        $sheet1 = Reference::create([
            'user_id'          => $user->id,
            'template_id'      => 'M',
            'template_name'    => 'Template M',
            'template_width'   => 160,
            'template_height'  => 35,
            'image_path'       => 'reference/test/s1-front.png',
            'filename'         => 's1-front.png',
            'session_key'      => $setKey . '-s1',
            'template_set_key' => $setKey,
            'side'             => 'front',
            'sheet_no'         => 1,
            'sheet_count'      => 2,
            'resolution_w'     => 1920,
            'resolution_h'     => 1080,
            'filesize'         => 1024,
        ]);
        $sheet2 = Reference::create([
            'user_id'          => $user->id,
            'template_id'      => 'M',
            'template_name'    => 'Template M',
            'template_width'   => 160,
            'template_height'  => 35,
            'image_path'       => 'reference/test/s2-front.png',
            'filename'         => 's2-front.png',
            'session_key'      => $setKey . '-s2',
            'template_set_key' => $setKey,
            'side'             => 'front',
            'sheet_no'         => 2,
            'sheet_count'      => 2,
            'resolution_w'     => 1920,
            'resolution_h'     => 1080,
            'filesize'         => 1024,
        ]);

        $found = Reference::forSet($setKey)->orderBy('sheet_no')->get();
        $this->assertCount(2, $found);
        $this->assertEquals($sheet1->id, $found[0]->id);
        $this->assertEquals($sheet2->id, $found[1]->id);
        $this->assertEquals($setKey, $found[0]->effectiveSetKey());
    }

    public function test_checking_session_set_code_and_defaults()
    {
        $user = $this->createTestUser();
        $ref = Reference::create([
            'user_id'         => $user->id,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'image_path'      => 'reference/test/r.png',
            'filename'        => 'r.png',
            'session_key'     => 'ref-sess-' . uniqid(),
            'side'            => 'front',
            'resolution_w'    => 1920,
            'resolution_h'    => 1080,
            'filesize'        => 1024,
        ]);

        $setCode = 'CHKSET-' . uniqid();
        $s2 = CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $ref->id,
            'batch_code'      => 'B2-' . uniqid(),
            'set_code'        => $setCode,
            'sheet_no'        => 2,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 4,
            'status'          => 'pending',
        ]);
        $s1 = CheckingSession::create([
            'user_id'         => $user->id,
            'reference_id'    => $ref->id,
            'batch_code'      => 'B1-' . uniqid(),
            'set_code'        => $setCode,
            'sheet_no'        => 1,
            'sheet_count'     => 2,
            'template_id'     => 'M',
            'template_name'   => 'Template M',
            'template_width'  => 160,
            'template_height' => 35,
            'total_slots'     => 4,
            'status'          => 'pending',
        ]);

        $sessions = CheckingSession::forSet($setCode)->get();
        $this->assertCount(2, $sessions);
        $this->assertEquals([1, 2], $sessions->pluck('sheet_no')->all());
        $this->assertEquals($s1->id, $sessions[0]->id);
        $this->assertEquals($s2->id, $sessions[1]->id);
    }

    public function test_check_ocr_results_unique_includes_sheet_no()
    {
        $user = $this->createTestUser();
        $code = 'CHK-' . uniqid();

        $r1 = CheckOcrResult::create([
            'user_id'            => $user->id,
            'check_session_code' => $code,
            'sheet_no'           => 1,
            'side'               => 'front',
            'label_slot'         => 1,
            'client_filename'    => 's1-front-1.png',
            'status'             => 'pending',
        ]);

        // Slot & side sama tapi sheet_no=2 harus diizinkan
        $r2 = CheckOcrResult::create([
            'user_id'            => $user->id,
            'check_session_code' => $code,
            'sheet_no'           => 2,
            'side'               => 'front',
            'label_slot'         => 1,
            'client_filename'    => 's2-front-1.png',
            'status'             => 'pending',
        ]);

        $this->assertNotEquals($r1->id, $r2->id);
        $this->assertEquals(1, $r1->sheet_no);
        $this->assertEquals(2, $r2->sheet_no);

        // Duplikat sheet_no + side + label_slot yang sama harus ditolak oleh unique constraint
        $this->expectException(QueryException::class);
        CheckOcrResult::create([
            'user_id'            => $user->id,
            'check_session_code' => $code,
            'sheet_no'           => 1,
            'side'               => 'front',
            'label_slot'         => 1,
            'client_filename'    => 'dup.png',
            'status'             => 'pending',
        ]);
    }
}
