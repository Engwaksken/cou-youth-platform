<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Payments\PaymentStartError;
use Illuminate\Http\Client\ConnectionException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PaymentStartErrorTest extends TestCase
{
    public function test_members_get_a_reason_they_can_act_on_without_provider_details(): void
    {
        $phone = PaymentStartError::forMember(new RuntimeException('A mobile money phone number is required.'));
        $this->assertSame('donor_phone', $phone['field']);

        $minimum = PaymentStartError::forMember(new RuntimeException('ioTec Pay accepts payments of at least 500.'));
        $this->assertSame('amount', $minimum['field']);
        $this->assertStringContainsString('at least 500', $minimum['message']);

        $setup = PaymentStartError::forMember(new RuntimeException('Unable to authenticate with MTN MoMo: {"error":"invalid_client","secret":"abc"}'));
        $this->assertSame('payment', $setup['field']);
        $this->assertStringContainsString('not working at the moment', $setup['message']);
        $this->assertStringNotContainsString('invalid_client', $setup['message']);

        $rejected = PaymentStartError::forMember(new RuntimeException('Airtel Money payment request was rejected: {"status":"DP00800001006"}'));
        $this->assertStringContainsString('turned down', $rejected['message']);
        $this->assertStringNotContainsString('DP008', $rejected['message']);

        $offline = PaymentStartError::forMember(new ConnectionException('cURL error 28: Operation timed out'));
        $this->assertStringContainsString('could not reach', $offline['message']);

        $this->assertSame(PaymentStartError::GENERIC, PaymentStartError::forMember(new RuntimeException('Something odd'))['message']);
    }
}
