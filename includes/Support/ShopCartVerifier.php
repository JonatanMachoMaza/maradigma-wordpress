<?php

declare(strict_types=1);

namespace Maradigma\Support;

/**
 * Reads a GET /shop-cart/{uuid} response and tells whether that cart is paid.
 *
 * The payment return URL is written by the browser, so it never proves a payment.
 * The booking modal applies the same rules in _verifiedShopCart().
 */
final class ShopCartVerifier
{
    /**
     * @param mixed  $response Decoded API response.
     * @param string $uuid     Cart requested by the visitor.
     * @return array{payload:array<string,mixed>,paid:bool}|null Null when the response is not that cart.
     */
    public static function verify(mixed $response, string $uuid): ?array
    {
        if ($uuid === '' || !\is_array($response) || ($response['status'] ?? null) !== 'success') {
            return null;
        }

        $payload = $response['data'] ?? null;
        if (
            !\is_array($payload)
            || !\is_array($payload['shop_cart'] ?? null)
            || ($payload['shop_cart']['uuid'] ?? null) !== $uuid
            || !empty($response['error'])
            || !empty($payload['error'])
            || (\array_key_exists('success', $response) && $response['success'] !== true)
            || (\array_key_exists('success', $payload) && $payload['success'] !== true)
            || (\array_key_exists('status', $payload) && $payload['status'] !== 'success')
        ) {
            return null;
        }

        return ['payload' => $payload, 'paid' => self::isPaid($response, $payload)];
    }

    /**
     * Only the cart's boolean is_paid confirms payment. Any other flag that disagrees rejects it.
     *
     * @param array<mixed> $response
     * @param array<mixed> $payload
     */
    private static function isPaid(array $response, array $payload): bool
    {
        if (($payload['is_paid'] ?? null) !== true) {
            return false;
        }

        $otherFlags = [
            [$payload, 'paid'],
            [$payload['payment'] ?? null, 'paid'],
            [$response, 'is_paid'],
            [$response, 'paid'],
            [$response['payment'] ?? null, 'paid'],
        ];
        foreach ($otherFlags as [$source, $key]) {
            if (\is_array($source) && \array_key_exists($key, $source) && $source[$key] !== true) {
                return false;
            }
        }

        return true;
    }
}
