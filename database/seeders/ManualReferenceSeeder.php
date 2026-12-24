<?php

namespace Database\Seeders;

use App\Models\ManualReference;
use App\Models\ManualReferenceSheet;
use App\Models\User;
use Illuminate\Database\Seeder;

class ManualReferenceSeeder extends Seeder
{
    /**
     * Seed data awal Reference Manual (ground truth) dari spesimen contoh:
     * - 20261223-1924..1927 (Adidas Cazadora Size L 1/2)
     * - 20261223-1928..1931 (Adidas Cazadora Size XS 1/2)
     *
     * @return void
     */
    public function run()
    {
        $owner = User::where('role', 'admin')->orderBy('id')->first()
            ?? User::orderBy('id')->first();

        $front1 = implode("\n", [
            'IMPORTADO POR:',
            'MX: Adidas Industrial S.A.',
            'de C.V. Avenida',
            'Insurgentes Sur 2475,',
            'Piso 11, Barrio Loreto,',
            'Álvaro Obregón,',
            'Ciudad de México,',
            'México, C.P. 01090',
            'RFC: AIN7902166C7',
            'CO: adidas Colombia Ltda.',
            'Codigo SIC: 805011074',
            'NIT: 805.011.074-2',
            'AR: adidas Argentina',
            'S.A. Cuyo',
            '3532/3512 -',
            'Edificio III. (CP 1640)',
            'Martinez, San Isidro,',
            'Buenos Aires,',
            'Argentina CUIT:',
            '30-68514022-1',
            'BR: adidas DO BRASIL',
            'LTDA',
            'CNPJ 42.274.696/',
            '0025-61',
        ]);

        $front2Prefix = [
            '1/2',
            'CAZADORA',
            'MADE IN INDONESIA / HECHO',
            'EN INDONESIA / FABRICADO NA',
            'INDONÉSIA / FABRIQUÉ EN',
            'INDONÉSIE',
        ];

        $front2Suffix = [
            'EN: BODY SHELL:',
            '70% POLYESTER/',
            '30% COTTON/ LINING:',
            '100% POLYESTER',
            'EXCLUSIVE OF TRIMMING',
            'AND DECORATION',
            'ES: EXTERIOR:',
            '70% poliéster/',
            '30% algodón/',
            'FORRO:',
            '100% poliéster',
            'EXCLUSIVO DE ADORNOS',
            'Y DECORACION',
        ];

        $back1 = implode("\n", [
            'PT: TRONCO MATERIAL',
            'EXTERIOR:',
            '70% POLIÉSTER/',
            '30% ALGODÃO/ FORRO:',
            '100% POLIÉSTER',
            'EXCLUSIVAMENTE',
            'DECORATIVO',
            'FR: MATÉRIAU DESSUS',
            'CORPS: 70% POLYESTER/',
            '30% COTON/ DOUBLURE:',
            '100% POLYESTER',
            'GARNITURE ET',
            'DÉCORATION',
            'NON-COMPRISE',
            'EN: MACHINE WASH COLD',
            'DELICATE CYCLE / DO NOT',
            'BLEACH / TUMBLE DRY LOW /',
            'COOL IRON IF NEEDED / DO',
            'NOT DRY CLEAN',
            'ES: LAVAR A MÁQUINA EN',
            'FRÍO CICLO DELICADO / NO',
            'USAR BLANQUEADOR /',
        ]);

        $back2 = implode("\n", [
            'SECADO EN SECADORA A',
            'BAJA TEMPERATURA /',
            'RETOQUE CON PLANCHA EN',
            'FRÍO / NO LAVAR EN SECO',
            'EN: DO NOT USE FABRIC',
            'SOFTENER/ USE MILD',
            'DETERGENT ONLY/ WASH',
            'WITH LIKE COLORS',
            'ES: NO USAR SUAVIZANTES',
            'TEXTILES/ USAR',
            'DETERGENTE NEUTRO/',
            'LAVAR CON COLORES',
            'SIMILARES',
            'PT: NÃO USAR AMACIANTE/',
            'USAR SOMENTE',
            'DETERGENTE SUAVE/',
            'LAVAR COM ROUPAS DE',
            'CORES SEMELHANTES',
            'FR: NE PAS UTILISER',
            "D'ASSOUPLISSEUR/",
            'UTILISER UN DÉTERGENT',
            'DOUX/ LAVER AVEC LES',
            'MÊMES COULEURS',
        ]);

        $presets = [
            [
                'name'        => 'Adidas Cazadora Size L (1/2) — Ground Truth Manual',
                'description' => 'Preset ground truth dari spesimen 20261223-1924..1927 (front1, front2, back1, back2).',
                'size_lines'  => [
                    'L',
                    'TALLA: G/GRANDE',
                    'TAM: G',
                ],
            ],
            [
                'name'        => 'Adidas Cazadora Size XS (1/2) — Ground Truth Manual',
                'description' => 'Preset ground truth dari spesimen 20261223-1928..1931 (front1, front2, back1, back2).',
                'size_lines'  => [
                    'XS',
                    'TALLA: EXCH/EXTRA',
                    'CHICA/EXP/EXTRA',
                    'PEQUEÑA',
                    'TAM: PP',
                ],
            ],
        ];

        foreach ($presets as $preset) {
            $manualRef = ManualReference::updateOrCreate(
                [
                    'name'      => $preset['name'],
                    'is_preset' => true,
                ],
                [
                    'user_id'     => $owner ? $owner->id : null,
                    'description' => $preset['description'],
                    'sheet_count' => 1,
                ]
            );

            ManualReferenceSheet::updateOrCreate(
                [
                    'manual_reference_id' => $manualRef->id,
                    'sheet_no'            => 1,
                ],
                [
                    'front1_text'  => $front1,
                    'front2_text'  => implode("\n", array_merge($front2Prefix, $preset['size_lines'], $front2Suffix)),
                    'back1_text'   => $back1,
                    'back2_text'   => $back2,
                    'front1_bold'  => ['IMPORTADO POR:', 'MX:', 'CO:', 'AR:', 'BR:'],
                    'front2_bold'  => ['TAM:', 'EN:', 'ES:'],
                    'back1_bold'   => ['PT:', 'FR:', 'EN:', 'ES:'],
                    'back2_bold'   => ['EN:', 'ES:', 'PT:', 'FR:'],
                    'front1_icons' => [],
                    'front2_icons' => [],
                    'back1_icons'  => [
                        'Machine Wash Cold Delicate',
                        'Do Not Bleach',
                        'Tumble Dry Low',
                        'Cool Iron',
                        'Do Not Dry Clean',
                    ],
                    'back2_icons'  => [],
                ]
            );
        }
    }
}
