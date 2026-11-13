<?php

namespace Tests\Unit\Support;

use App\Support\HojeEmCuiaba;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class HojeEmCuiabaTest extends TestCase
{
    public function test_de_noite_em_cuiaba_o_dia_ainda_nao_virou(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-16 02:30:00', 'UTC'));

        $this->assertSame('2026-11-15', HojeEmCuiaba::data());
        $this->assertSame('2026-11-15 00:00:00', HojeEmCuiaba::inicio()->format('Y-m-d H:i:s'));
        $this->assertSame('America/Cuiaba', HojeEmCuiaba::inicio()->getTimezone()->getName());
    }

    public function test_de_dia_coincide_com_utc(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-16 15:00:00', 'UTC'));

        $this->assertSame('2026-11-16', HojeEmCuiaba::data());
    }
}
