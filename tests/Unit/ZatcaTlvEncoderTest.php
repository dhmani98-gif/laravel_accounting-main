<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Zatca\ZatcaTlvEncoder;
use PHPUnit\Framework\TestCase;

class ZatcaTlvEncoderTest extends TestCase
{
    public function test_it_encodes_and_decodes_utf8_arabic_seller_name_with_exact_byte_lengths(): void
    {
        $encoder = new ZatcaTlvEncoder();
        $tags = [
            1 => 'شركة الرياض للتجارة',
            2 => '300123456700003',
            3 => '2026-03-15T14:30:00Z',
            4 => '1150.00',
            5 => '150.00',
            6 => 'YWJjZGVmMTIzNDU2Nzg5MA==',
        ];

        $base64 = $encoder->encode($tags);
        $decoded = $encoder->decode($base64);

        $this->assertSame($tags, $decoded);

        // Verify raw byte length of tag 1 equals strlen() (UTF-8 bytes, not mb_strlen())
        $binary = base64_decode($base64, true);
        $this->assertSame(1, ord($binary[0]));
        $this->assertSame(strlen($tags[1]), ord($binary[1]));
    }
}
