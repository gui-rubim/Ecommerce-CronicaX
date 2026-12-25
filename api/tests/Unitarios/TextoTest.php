<?php

namespace Tests\Unitarios;

use App\Texto;
use PHPUnit\Framework\TestCase;

final class TextoTest extends TestCase
{
    public function test_gera_slug(): void
    {
        $this->assertSame('audio-reuniao-27', Texto::slug('  Áudio & Reunião: 27" '));
    }
}
