<?php

namespace Tests\Unit;

use App\Support\UkContactNormalizer;
use PHPUnit\Framework\TestCase;

class UkContactNormalizerTest extends TestCase
{
    public function test_mobile_becomes_e164_without_spaces(): void
    {
        $this->assertSame('+447123456789', UkContactNormalizer::toE164('07123 456789'));
        $this->assertSame('+447503651476', UkContactNormalizer::toE164('07503651476'));
    }

    public function test_invalid_phone_is_not_sent_to_ads(): void
    {
        $this->assertNull(UkContactNormalizer::toE164('not-a-phone'));
        $this->assertNull(UkContactNormalizer::toE164(''));
    }
}
