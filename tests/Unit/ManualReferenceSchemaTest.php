<?php

namespace Tests\Unit;

use App\Models\CheckCapture;
use App\Models\CheckOcrResult;
use App\Models\CheckingSession;
use App\Models\ManualReference;
use App\Models\ManualReferenceSheet;
use App\Models\User;
use Database\Seeders\ManualReferenceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ManualReferenceSchemaTest extends TestCase
{
    use DatabaseTransactions;

    private function createTestUser(): User
    {
        return User::create([
            'name'      => 'ManualRef Tester',
            'username'  => 'mref_' . uniqid(),
            'email'     => 'mref_' . uniqid() . '@example.com',
            'nik'       => str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
            'role'      => 'operator',
            'is_active' => true,
            'password'  => bcrypt('secret'),
        ]);
    }

    public function test_schema_columns_and_tables_exist()
    {
        $this->assertTrue(Schema::hasTable('manual_references'));
        $this->assertTrue(Schema::hasTable('manual_reference_sheets'));
        $this->assertTrue(Schema::hasColumns('manual_reference_sheets', [
            'front1_bold',
            'front2_bold',
            'back1_bold',
            'back2_bold',
            'front1_icons',
            'front2_icons',
            'back1_icons',
            'back2_icons',
        ]));
        $this->assertTrue(Schema::hasColumns('checking_sessions', [
            'manual_reference_id',
            'is_manual_test',
            'input_source',
        ]));
        $this->assertTrue(Schema::hasColumns('check_captures', [
            'manual_reference_id',
            'is_manual_test',
            'input_source',
        ]));
        $this->assertTrue(Schema::hasColumns('check_ocr_results', [
            'manual_reference_id',
            'is_manual_test',
        ]));
    }

    public function test_manual_reference_and_sheets_relations_and_unique_sheet_no()
    {
        $user = $this->createTestUser();

        $manualRef = ManualReference::create([
            'user_id'     => $user->id,
            'name'        => 'Test Manual Set ' . uniqid(),
            'description' => 'Testing 2 sheets',
            'sheet_count' => 2,
            'is_preset'   => false,
        ]);

        $sheet1 = ManualReferenceSheet::create([
            'manual_reference_id' => $manualRef->id,
            'sheet_no'            => 1,
            'front1_text'         => 'FRONT 1 TEXT',
            'front2_text'         => 'FRONT 2 TEXT',
            'back1_text'          => 'BACK 1 TEXT',
            'back2_text'          => 'none',
        ]);

        ManualReferenceSheet::create([
            'manual_reference_id' => $manualRef->id,
            'sheet_no'            => 2,
            'front1_text'         => 'SHEET 2 FRONT 1',
            'front2_text'         => 'none',
            'back1_text'          => 'none',
            'back2_text'          => 'none',
        ]);

        $manualRef->refresh();
        $this->assertCount(2, $manualRef->sheets);
        $this->assertSame([
            '1' => 'FRONT 1 TEXT',
            '2' => 'FRONT 2 TEXT',
            '3' => 'BACK 1 TEXT',
            '4' => 'none',
        ], $sheet1->toSlotMap());

        $sheet1->update([
            'front1_bold'  => ['IMPORTADO POR:', 'MX:'],
            'back1_icons'  => ['Machine Wash Cold Delicate', 'Do Not Bleach'],
            'front1_icons' => [],
        ]);
        $sheet1->refresh();

        $this->assertSame(['IMPORTADO POR:', 'MX:'], $sheet1->toBoldSlotMap()['1']);
        $this->assertNull($sheet1->toBoldSlotMap()['2']);
        $this->assertSame([], $sheet1->toIconSlotMap()['1']);
        $this->assertNull($sheet1->toIconSlotMap()['2']);
        $this->assertSame(['Machine Wash Cold Delicate', 'Do Not Bleach'], $sheet1->toIconSlotMap()['3']);

        $boldPayload = ManualReferenceSheet::buildBoldLinesPayload(['IMPORTADO POR:']);
        $this->assertSame([['text' => 'IMPORTADO POR:', 'is_bold' => true, 'bold_prefix' => null]], $boldPayload);

        $iconPayload = ManualReferenceSheet::buildIconSummaryPayload(['Machine Wash Cold Delicate', 'Do Not Bleach']);
        $this->assertSame(2, $iconPayload['icon_count']);
        $this->assertTrue($iconPayload['is_manual']);
        $this->assertSame('[Machine Wash Cold Delicate, Do Not Bleach]', $iconPayload['formatted_text']);
        $this->assertTrue($iconPayload['icons'][0]['manual_symbol']);

        // Unique constraint (manual_reference_id, sheet_no)
        $this->expectException(QueryException::class);
        ManualReferenceSheet::create([
            'manual_reference_id' => $manualRef->id,
            'sheet_no'            => 1,
            'front1_text'         => 'DUPLICATE',
        ]);
    }

    public function test_checking_session_manual_test_flags_and_scopes()
    {
        $user = $this->createTestUser();

        $manualRef = ManualReference::create([
            'user_id'     => $user->id,
            'name'        => 'Manual Scope Test ' . uniqid(),
            'sheet_count' => 1,
        ]);

        $manualSession = CheckingSession::create([
            'user_id'             => $user->id,
            'reference_id'        => null,
            'manual_reference_id' => $manualRef->id,
            'is_manual_test'      => true,
            'input_source'        => 'upload',
            'batch_code'          => 'CHK-MT-' . uniqid(),
            'template_id'         => 'MAN',
            'template_name'       => mb_substr($manualRef->name, 0, 50),
            'template_width'      => 160,
            'template_height'     => 35,
            'total_slots'         => 4,
            'status'              => 'pending',
        ])->fresh();

        $this->assertNull($manualSession->reference_id);
        $this->assertTrue($manualSession->is_manual_test);
        $this->assertSame('upload', $manualSession->input_source);
        $this->assertNotNull($manualSession->manualReference);
        $this->assertSame($manualRef->id, $manualSession->manualReference->id);

        $this->assertTrue(CheckingSession::manualTests()->where('id', $manualSession->id)->exists());
        $this->assertFalse(CheckingSession::production()->where('id', $manualSession->id)->exists());

        $manualCapture = CheckCapture::create([
            'checking_session_id' => $manualSession->id,
            'user_id'             => $user->id,
            'reference_id'        => null,
            'manual_reference_id' => $manualRef->id,
            'is_manual_test'      => true,
            'input_source'        => 'upload',
            'slot_number'         => 1,
            'image_path'          => 'check-captures/manual-scope.png',
            'filename_original'   => 'manual-scope.png',
            'filename_stored'     => 'manual-scope.png',
            'resolution_w'        => 100,
            'resolution_h'        => 100,
            'filesize'            => 512,
            'mime_type'           => 'image/png',
            'status'              => 'pending',
        ])->fresh();

        $this->assertTrue($manualCapture->is_manual_test);
        $this->assertSame($manualRef->id, $manualCapture->manual_reference_id);
        $this->assertSame('upload', $manualCapture->input_source);
        $this->assertSame($manualRef->id, $manualCapture->manualReference->id);
        $this->assertTrue(CheckCapture::manualTests()->where('id', $manualCapture->id)->exists());
        $this->assertFalse(CheckCapture::production()->where('id', $manualCapture->id)->exists());

        $ocrResult = CheckOcrResult::create([
            'user_id'             => $user->id,
            'manual_reference_id' => $manualRef->id,
            'is_manual_test'      => true,
            'check_session_code'  => 'CHK-OCR-MT-' . uniqid(),
            'sheet_no'            => 1,
            'side'                => 'front',
            'label_slot'          => 1,
            'client_filename'     => 'manual-ocr-test.png',
            'status'              => 'done',
        ])->fresh();

        $this->assertTrue($ocrResult->is_manual_test);
        $this->assertSame($manualRef->id, $ocrResult->manual_reference_id);
        $this->assertSame($manualRef->id, $ocrResult->manualReference->id);
    }

    public function test_manual_reference_seeder_is_idempotent_and_populates_preset()
    {
        $seeder = new ManualReferenceSeeder();
        $seeder->run();
        $seeder->run();

        $presets = ManualReference::where('is_preset', true)
            ->where('name', 'Adidas Cazadora Size L (1/2) — Ground Truth Manual')
            ->get();

        $this->assertCount(1, $presets);
        $preset = $presets->first();
        $this->assertSame(1, $preset->sheet_count);
        $this->assertCount(1, $preset->sheets);

        $sheet = $preset->sheets->first();
        $this->assertStringContainsString('IMPORTADO POR:', (string) $sheet->front1_text);
        $this->assertStringContainsString('CAZADORA', (string) $sheet->front2_text);
        $this->assertStringContainsString('MACHINE WASH COLD', (string) $sheet->back1_text);
        $this->assertStringContainsString('SECADO EN SECADORA A', (string) $sheet->back2_text);
        $this->assertSame(['IMPORTADO POR:', 'MX:', 'CO:', 'AR:', 'BR:'], $sheet->front1_bold);
        $this->assertSame([], $sheet->front1_icons);
        $this->assertCount(5, $sheet->back1_icons);
        $this->assertSame('Machine Wash Cold Delicate', $sheet->back1_icons[0]);

        $presetsXs = ManualReference::where('is_preset', true)
            ->where('name', 'Adidas Cazadora Size XS (1/2) — Ground Truth Manual')
            ->get();

        $this->assertCount(1, $presetsXs);
        $presetXs = $presetsXs->first();
        $this->assertSame(1, $presetXs->sheet_count);
        $this->assertCount(1, $presetXs->sheets);

        $sheetXs = $presetXs->sheets->first();
        $this->assertStringContainsString('IMPORTADO POR:', (string) $sheetXs->front1_text);
        $this->assertStringContainsString('EXCH/EXTRA', (string) $sheetXs->front2_text);
        $this->assertStringContainsString('TAM: PP', (string) $sheetXs->front2_text);
        $this->assertStringContainsString('MACHINE WASH COLD', (string) $sheetXs->back1_text);
        $this->assertStringContainsString('SECADO EN SECADORA A', (string) $sheetXs->back2_text);
        $this->assertSame(['PT:', 'FR:', 'EN:', 'ES:'], $sheetXs->back1_bold);
        $this->assertCount(5, $sheetXs->back1_icons);

        $presetsAmst = ManualReference::where('is_preset', true)
            ->where('name', 'Adidas Amsterdam Page 1/4 Multi-Script — Ground Truth Manual')
            ->get();

        $this->assertCount(1, $presetsAmst);
        $presetAmst = $presetsAmst->first();
        $this->assertSame(1, $presetAmst->sheet_count);
        $this->assertCount(1, $presetAmst->sheets);

        $sheetAmst = $presetAmst->sheets->first();
        $this->assertStringContainsString('ET: LOPUTUSVAHENDIT MITTE', (string) $sheetAmst->front1_text);
        $this->assertStringContainsString('بلد المنشأ : اندونسيا', (string) $sheetAmst->front2_text);
        $this->assertStringContainsString('DE: KEINEN WEICHSPUELER', (string) $sheetAmst->back1_text);
        $this->assertStringContainsString('NL: GEEN WASVERZACHTER', (string) $sheetAmst->back2_text);
        $this->assertSame(['ET:', 'LV:', 'LT:', 'PL:', 'UK:'], $sheetAmst->front1_bold);
        $this->assertSame(['NL:', 'DA:', 'SV:', 'FI:', 'NO:'], $sheetAmst->back2_bold);
        $this->assertCount(5, $sheetAmst->front2_icons);
        $this->assertSame([], $sheetAmst->back1_icons);

        $presetsGlove = ManualReference::where('is_preset', true)
            ->where('name', 'Adidas Glove Page 2/4 Multi-Script — Ground Truth Manual')
            ->get();

        $this->assertCount(1, $presetsGlove);
        $presetGlove = $presetsGlove->first();
        $this->assertSame(1, $presetGlove->sheet_count);
        $this->assertCount(1, $presetGlove->sheets);

        $sheetGlove = $presetGlove->sheets->first();
        $this->assertStringContainsString('DE: VORDERSEITE: 87% POLYAMID', (string) $sheetGlove->front1_text);
        $this->assertStringContainsString('NEMUDOMA VZEMITE IZ', (string) $sheetGlove->front2_text);
        $this->assertStringContainsString('EL: ΜΗ ΧΡΗΣΙΜΟΠΟΙΕΙΤΕ ΜΑΛΑΚΤΙΚΑ', (string) $sheetGlove->back1_text);
        $this->assertStringContainsString('KK: ЖҰМСАРТАТЫН ШАЙҚАҒЫШ', (string) $sheetGlove->back2_text);
        $this->assertSame(['DE:', 'FR:', 'ES:'], $sheetGlove->front1_bold);
        $this->assertSame(['CS:', 'SK:', 'HU:', 'RO:', 'SL:'], $sheetGlove->front2_bold);
        $this->assertSame(['EL:', 'TR:', 'RU:', 'BG:', 'HR:'], $sheetGlove->back1_bold);
        $this->assertSame(['KK:', 'SR:', 'AR:', 'EN (US):', 'EN (EU):'], $sheetGlove->back2_bold);
        $this->assertSame([], $sheetGlove->front1_icons);
        $this->assertSame([], $sheetGlove->back2_icons);

        $presetsGlove3 = ManualReference::where('is_preset', true)
            ->where('name', 'Adidas Glove Page 3/4 Multi-Script — Ground Truth Manual')
            ->get();

        $this->assertCount(1, $presetsGlove3);
        $presetGlove3 = $presetsGlove3->first();
        $this->assertSame(1, $presetGlove3->sheet_count);
        $this->assertCount(1, $presetGlove3->sheets);

        $sheetGlove3 = $presetGlove3->sheets->first();
        $this->assertStringContainsString('VNUTORNÁ: 100% POLYESTER', (string) $sheetGlove3->front1_text);
        $this->assertStringContainsString('Page 3/4', (string) $sheetGlove3->front2_text);
        $this->assertStringContainsString('ÕLATÄIDIS:', (string) $sheetGlove3->back1_text);
        $this->assertStringContainsString('UK: ПЕРЕДНЯ ЧАСТИНА ОБОЛОНКИ:', (string) $sheetGlove3->back2_text);
        $this->assertSame(['CS:', 'SK:', 'HU:', 'RO:'], $sheetGlove3->front1_bold);
        $this->assertSame(['PT:', 'IT:', 'NL:', 'DA:'], $sheetGlove3->front2_bold);
        $this->assertSame(['SV:', 'FI:', 'NO:', 'ET:'], $sheetGlove3->back1_bold);
        $this->assertSame(['LV:', 'LT:', 'PL:', 'UK:'], $sheetGlove3->back2_bold);
        $this->assertSame([], $sheetGlove3->front1_icons);
        $this->assertSame([], $sheetGlove3->back2_icons);

        $presetsGlove4 = ManualReference::where('is_preset', true)
            ->where('name', 'Adidas Glove Page 4/4 Multi-Script — Ground Truth Manual')
            ->get();

        $this->assertCount(1, $presetsGlove4);
        $presetGlove4 = $presetsGlove4->first();
        $this->assertSame(1, $presetGlove4->sheet_count);
        $this->assertCount(1, $presetGlove4->sheets);

        $sheetGlove4 = $presetGlove4->sheets->first();
        $this->assertSame('none', $sheetGlove4->front1_text);
        $this->assertStringContainsString('Page 4/4', (string) $sheetGlove4->front2_text);
        $this->assertStringContainsString('BG: ПРЕДНИЦА: 87% НАЙЛОН', (string) $sheetGlove4->back1_text);
        $this->assertStringContainsString('Oreškovićeva 6 H, 10000 Zagreb', (string) $sheetGlove4->back2_text);
        $this->assertNull($sheetGlove4->front1_bold);
        $this->assertSame(['SL:', 'EL:', 'TR:', 'RU:'], $sheetGlove4->front2_bold);
        $this->assertSame(['BG:', 'HR:', 'KK:', 'SR:'], $sheetGlove4->back1_bold);
        $this->assertSame(['AR:', 'UK:', 'HR:', 'EG:'], $sheetGlove4->back2_bold);
        $this->assertSame([], $sheetGlove4->front1_icons);
        $this->assertSame([], $sheetGlove4->back2_icons);
    }
}
