<?php

namespace App\Support;

/**
 * Identitas toko (alamat, WhatsApp) dari config/store.php.
 */
class Store
{
    public static function addressLine(): string
    {
        $a = config('store.address');

        return "{$a['street']} {$a['city']} {$a['postal_code']}, {$a['region']}, {$a['country']}";
    }

    public static function whatsappUrl(?string $text = null): string
    {
        $url = 'https://wa.me/'.config('store.whatsapp');

        return $text ? $url.'?text='.rawurlencode($text) : $url;
    }

    /** schema.org BookStore (LocalBusiness) untuk JSON-LD. */
    public static function jsonLd(): array
    {
        $a = config('store.address');

        return [
            '@type' => 'BookStore',
            '@id' => route('home').'#store',
            'name' => config('store.name'),
            'description' => config('store.description'),
            'url' => route('home'),
            'logo' => asset('logo.png'),
            'image' => asset('og-default.png'),
            'telephone' => '+'.config('store.whatsapp'),
            'email' => config('store.email'),
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $a['street'],
                'addressLocality' => $a['city'],
                'postalCode' => $a['postal_code'],
                'addressRegion' => $a['region'],
                'addressCountry' => $a['country_code'],
            ],
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'telephone' => '+'.config('store.whatsapp'),
                'availableLanguage' => ['Indonesian'],
            ],
        ];
    }
}
