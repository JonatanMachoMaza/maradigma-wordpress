<?php

declare(strict_types=1);

namespace Maradigma\Tests\Unit\Support;

use Maradigma\Support\ShopCartVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShopCartVerifierTest extends TestCase
{
    private const UUID = '3cb6a1c6-335c-4ddb-b51d-584c4e1c9c6d';

    public function testPaidCartIsConfirmed(): void
    {
        $response = self::response(['is_paid' => true]);

        self::assertSame(
            ['payload' => $response['data'], 'paid' => true],
            ShopCartVerifier::verify($response, self::UUID)
        );
    }

    public function testMatchingFlagsDoNotBlockAPaidCart(): void
    {
        $response = self::response(
            ['is_paid' => true, 'paid' => true, 'payment' => ['paid' => true, 'reference' => 'R1']],
            ['success' => true, 'is_paid' => true]
        );

        self::assertTrue(ShopCartVerifier::verify($response, self::UUID)['paid'] ?? null);
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $root
     */
    #[DataProvider('unpaidCarts')]
    public function testUnpaidCartIsFoundButNotConfirmed(array $data, array $root = []): void
    {
        $verified = ShopCartVerifier::verify(self::response($data, $root), self::UUID);

        self::assertNotNull($verified);
        self::assertFalse($verified['paid']);
    }

    /**
     * @return iterable<string,array{0:array<string,mixed>,1?:array<string,mixed>}>
     */
    public static function unpaidCarts(): iterable
    {
        yield 'is_paid false' => [['is_paid' => false]];
        yield 'is_paid missing' => [[]];
        yield 'is_paid null' => [['is_paid' => null]];
        yield 'is_paid text false' => [['is_paid' => 'false']];
        yield 'is_paid text true' => [['is_paid' => 'true']];
        yield 'is_paid text 0' => [['is_paid' => '0']];
        yield 'is_paid number 1' => [['is_paid' => 1]];
        yield 'payment reference alone' => [['payment' => ['reference' => 'R1']]];
        yield 'payment.paid alone' => [['payment' => ['paid' => true]]];
        yield 'paid alone' => [['paid' => true]];
        yield 'conflicting paid' => [['is_paid' => true, 'paid' => false]];
        yield 'conflicting payment.paid' => [['is_paid' => true, 'payment' => ['paid' => 'false']]];
        yield 'conflicting root is_paid' => [['is_paid' => true], ['is_paid' => false]];
        yield 'conflicting root paid' => [['is_paid' => true], ['paid' => null]];
        yield 'conflicting root payment.paid' => [['is_paid' => true], ['payment' => ['paid' => 0]]];
    }

    #[DataProvider('invalidResponses')]
    public function testResponseThatIsNotThatCartIsRejected(mixed $response): void
    {
        self::assertNull(ShopCartVerifier::verify($response, self::UUID));
    }

    /**
     * @return iterable<string,array{mixed}>
     */
    public static function invalidResponses(): iterable
    {
        $paid = ['is_paid' => true];

        yield 'cart does not exist' => [['status' => 'error', 'message' => 'Shop cart not exists']];
        yield 'error that carries paid data' => [self::response($paid, ['status' => 'error'])];
        yield 'no status' => [['success' => true, 'data' => self::response($paid)['data']]];
        yield 'flat payload' => [['status' => 'success', 'is_paid' => true, 'uuid' => self::UUID]];
        yield 'result instead of data' => [['status' => 'success', 'result' => self::response($paid)['data']]];
        yield 'root error' => [self::response($paid, ['error' => 'denied'])];
        yield 'root success false' => [self::response($paid, ['success' => false])];
        yield 'root success text' => [self::response($paid, ['success' => 'true'])];
        yield 'data error' => [self::response($paid + ['error' => 'denied'])];
        yield 'data success false' => [self::response($paid + ['success' => false])];
        yield 'data status error' => [self::response($paid + ['status' => 'error'])];
        yield 'another cart' => [self::response(['shop_cart' => ['uuid' => 'another-cart'], 'is_paid' => true])];
        yield 'cart without uuid' => [self::response(['shop_cart' => ['id' => 1], 'is_paid' => true])];
        yield 'cart missing' => [['status' => 'success', 'data' => $paid]];
        yield 'not an array' => ['success'];
        yield 'null' => [null];
    }

    public function testEmptyUuidIsRejected(): void
    {
        self::assertNull(ShopCartVerifier::verify(
            self::response(['shop_cart' => ['uuid' => ''], 'is_paid' => true]),
            ''
        ));
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $root
     * @return array<string,mixed>
     */
    private static function response(array $data = [], array $root = []): array
    {
        return $root + [
            'status' => 'success',
            'data' => $data + ['shop_cart' => ['uuid' => self::UUID]],
        ];
    }
}
