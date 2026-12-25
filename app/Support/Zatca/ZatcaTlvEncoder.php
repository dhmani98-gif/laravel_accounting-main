<?php

declare(strict_types=1);

namespace App\Support\Zatca;

use InvalidArgumentException;

class ZatcaTlvEncoder
{
    /**
     * Encode ZATCA Phase 1 (Tags 1–5) and optional Phase 2 (Tags 6–9) into Base64 TLV.
     *
     * Tag 1: Seller's name (UTF-8)
     * Tag 2: VAT registration number (15 digits)
     * Tag 3: Timestamp (ISO-8601 UTC, e.g. 2026-03-15T14:30:00Z)
     * Tag 4: Invoice total (with VAT, 2 decimal places)
     * Tag 5: VAT total (2 decimal places)
     * Tag 6: Hash of XML invoice (Base64 SHA-256, optional Phase 2)
     * Tag 7: ECDSA signature (optional Phase 2)
     * Tag 8: ECDSA public key (optional Phase 2)
     * Tag 9: ECDSA signature of cryptographic stamp (optional Phase 2)
     *
     * @param  array<int, string>  $tags
     */
    public function encode(array $tags): string
    {
        ksort($tags);
        $binary = '';

        foreach ($tags as $tag => $value) {
            if (! is_int($tag) || $tag < 1 || $tag > 255) {
                throw new InvalidArgumentException('ZATCA TLV tag must be an integer between 1 and 255.');
            }

            $bytes = (string) $value;
            $length = strlen($bytes);

            if ($length > 255) {
                throw new InvalidArgumentException(sprintf('ZATCA TLV tag %d exceeds maximum single-byte length (255 bytes).', $tag));
            }

            $binary .= chr($tag) . chr($length) . $bytes;
        }

        return base64_encode($binary);
    }

    /**
     * Decode a Base64 ZATCA TLV QR string back into a [tag => value] map.
     *
     * @return array<int, string>
     */
    public function decode(string $base64): array
    {
        $binary = base64_decode($base64, true);
        if ($binary === false) {
            throw new InvalidArgumentException('Invalid Base64 ZATCA TLV payload.');
        }

        $result = [];
        $offset = 0;
        $totalLength = strlen($binary);

        while ($offset < $totalLength) {
            if ($offset + 2 > $totalLength) {
                throw new InvalidArgumentException('Truncated ZATCA TLV header.');
            }

            $tag = ord($binary[$offset]);
            $length = ord($binary[$offset + 1]);
            $offset += 2;

            if ($offset + $length > $totalLength) {
                throw new InvalidArgumentException(sprintf('Truncated ZATCA TLV value for tag %d.', $tag));
            }

            $result[$tag] = substr($binary, $offset, $length);
            $offset += $length;
        }

        return $result;
    }
}
