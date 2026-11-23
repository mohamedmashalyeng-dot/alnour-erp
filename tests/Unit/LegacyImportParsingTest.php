<?php

namespace Tests\Unit;

use App\Modules\Imports\Legacy\ArithmeticEvaluator;
use App\Modules\Imports\Legacy\PrescriptionParser;
use App\Modules\Imports\Legacy\ProductMapper;
use Tests\TestCase;

class LegacyImportParsingTest extends TestCase
{
    public function test_prescriptions_in_the_shop_notation(): void
    {
        $this->assertSame(
            ['od_sph' => -500, 'od_cyl' => -100, 'od_axis' => 45, 'os_sph' => -225, 'os_cyl' => -225, 'os_axis' => 100, 'add' => 250],
            PrescriptionParser::parse('R(-5.0/-1.0/45) & L(-2.25/-2.25/100)&(add+2.50)'),
        );
        $this->assertSame(
            ['od_sph' => 50, 'od_cyl' => null, 'od_axis' => null, 'os_sph' => 125, 'os_cyl' => -75, 'os_axis' => 5, 'add' => null],
            PrescriptionParser::parse('R(+0.50) & L(+1.25/-0.75/5)'),
        );
        $this->assertSame(0, PrescriptionParser::parse('PLANO')['od_sph']);
        $this->assertNull(PrescriptionParser::parse('ديلشنز هني/ويلد جرين'));
    }

    public function test_simple_formulas_are_evaluated_without_eval(): void
    {
        $this->assertSame(385.0, ArithmeticEvaluator::evaluate('105+280'));
        $this->assertSame(1654.0, ArithmeticEvaluator::evaluate('1647+1+27-20-1+1-1'));
        $this->assertSame(14.0, ArithmeticEvaluator::evaluate('2*(3+4)'));
        $this->assertNull(ArithmeticEvaluator::evaluate('1/0'));
        $this->assertNull(ArithmeticEvaluator::evaluate('system(1)'));
        $this->assertNull(ArithmeticEvaluator::evaluate('2+'));
    }

    public function test_inventory_rows_map_to_products(): void
    {
        $frame = ProductMapper::map(['الشكل' => 'مربع', 'CLAS' => 'UNI', 'الخامه' => 'ss', 'وصف الكود' => 'Full fram',
            '#' => '=1100*Table152[[#This Row],[الرصيد]]', 'المورد' => 'luxflex', 'BRAND' => 'ROSE KAZAN'], 'FT5661-B');
        $this->assertSame('frame', $frame['type']);
        $this->assertSame('إطار مربع FT5661-B', $frame['name']);
        $this->assertSame(110000, $frame['selling']);
        $this->assertSame(['unisex', 'stainless_steel', 'full_rim'], [$frame['gender'], $frame['frame_material'], $frame['frame_type']]);
        $this->assertSame(['ROSE KAZAN', 'لوكس فليكس'], [$frame['brand'], $frame['supplier']]);

        $sun = ProductMapper::map(['#' => '=Table15[[#This Row],[الرصيد]]*500', 'الشكل' => 'شمس'], 'شمس كبار');
        $this->assertSame('sunglasses', $sun['type']);
        $this->assertSame('نظارة شمس كبار', $sun['name']);
        $this->assertSame(50000, $sun['selling']);

        // supplier names written in the BRAND column are suppliers, not brands
        $this->assertSame([null, 'البارون'], [ProductMapper::map(['BRAND' => 'البارون'], 'X1')['brand'], ProductMapper::map(['BRAND' => 'البارون'], 'X1')['supplier']]);
    }
}
