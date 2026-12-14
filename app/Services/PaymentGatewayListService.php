<?php

namespace App\Services;

class PaymentGatewayListService
{
    /**
     * @return array<string, string>
     */
    public function gatewayRouteMap(): array
    {
        return [
            'flutterwave' => 'flutterwave',
            'mercadopago' => 'mercadopago',
            'cashfree' => 'cashfree',
            'paystack' => 'paystack',
            'razorpay' => 'razorpay',
            'stripe' => 'stripe',
            'khalti' => 'khalti',
            'xendit' => 'xendit',
            'flexpaie' => 'flexpaie',
            'openpix' => 'openpix',
            'myfatoora' => 'myfatoora',
            'paymongo' => 'paymongo',
            'paypal' => 'paypal',
            'fedapay' => 'fedapay',
            'sslcommerz' => 'sslcommerz',
            'pawapay' => 'pawapay',
        ];
    }

    /**
     * @return array<int, array{gateway: string, enabled: bool, image: string, url: string}>
     */
    public function listForTripTransformer(): array
    {
        $flags = $this->enabledFlags();
        $gateways = [];

        foreach ($this->gatewayImages() as $gateway => $image) {
            $gateways[] = [
                'gateway' => $this->toCamelCase($gateway),
                'enabled' => $flags["enable_{$gateway}"] ?? false,
                'image' => $image,
                'url' => route($this->gatewayRouteMap()[$gateway] ?? $gateway),
            ];
        }

        return $gateways;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForApi(bool $includeSavedCards = true): array
    {
        $flags = $this->enabledFlags();
        $payment_gateways = [];

        if ($includeSavedCards && auth()->check()) {
            $car_details = auth()->user()->userCards;

            if ($car_details) {
                foreach ($car_details as $car_detail) {
                    $payment_gateways[] = [
                        'is_card' => true,
                        'gateway' => $car_detail->last_number,
                        'enabled' => true,
                        'image' => $car_detail->card_type,
                        'url' => $car_detail->card_token,
                    ];
                }
            }
        }

        foreach ($this->gatewayImages() as $gateway => $image) {
            $payment_gateways[] = [
                'is_card' => false,
                'gateway' => $this->toCamelCase($gateway),
                'enabled' => $flags["enable_{$gateway}"] ?? false,
                'image' => $image,
                'url' => route($this->gatewayRouteMap()[$gateway] ?? $gateway),
            ];
        }

        return $payment_gateways;
    }

    /**
     * @return array<int, array{gateway: string, enabled: bool, image: string, url: string}>
     */
    public function listEnabled(): array
    {
        return array_values(array_filter(
            $this->listForApi(false),
            fn (array $gateway) => ! empty($gateway['enabled'])
        ));
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function buildUrl(string $routeName, array $params): string
    {
        return route($routeName, $params).'?'.http_build_query(array_filter($params, fn ($value) => $value !== null && $value !== ''));
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function buildFoodCheckoutUrl(string $gatewayKey, array $params): string
    {
        $routeName = $this->gatewayRouteMap()[$gatewayKey] ?? $gatewayKey;
        $baseUrl = route($routeName);

        return $baseUrl.'?'.http_build_query(array_merge([
            'payment_for' => 'food',
        ], array_filter($params, fn ($value) => $value !== null && $value !== '')));
    }

    /**
     * @return array<string, bool>
     */
    private function enabledFlags(): array
    {
        $flags = [];

        foreach (array_keys($this->gatewayImages()) as $gateway) {
            $flags["enable_{$gateway}"] = get_payment_settings("enable_{$gateway}") == '1';
        }

        return $flags;
    }

    /**
     * @return array<string, string>
     */
    private function gatewayImages(): array
    {
        return [
            'flutterwave' => asset('assets/img/flutterwave.png'),
            'mercadopago' => asset('assets/img/mercadepago.png'),
            'cashfree' => asset('assets/img/cashfree.png'),
            'paystack' => asset('assets/img/paystack.png'),
            'razorpay' => asset('assets/img/razor.png'),
            'stripe' => asset('assets/img/stripe.png'),
            'khalti' => asset('assets/img/khalti.png'),
            'xendit' => asset('assets/img/xendit-logo.jpg'),
            'flexpaie' => asset('assets/img/flexpaie.png'),
            'openpix' => asset('assets/img/openpix.png'),
            'myfatoora' => asset('assets/img/myfatoora.png'),
            'paymongo' => asset('assets/img/paymongo.png'),
            'paypal' => asset('assets/img/paypal.png'),
            'fedapay' => asset('assets/img/fedapay.svg'),
            'sslcommerz' => asset('assets/img/sslcommerz.png'),
            'pawapay' => asset('assets/img/pawapay.png'),
        ];
    }

    public function toCamelCase(string $string): string
    {
        $string = preg_replace('/[^a-zA-Z0-9\s]/', '', $string);
        $words = explode(' ', strtolower($string));
        $camelCaseString = array_shift($words) ?: '';

        foreach ($words as $word) {
            $camelCaseString .= ucfirst($word);
        }

        return $camelCaseString;
    }
}
