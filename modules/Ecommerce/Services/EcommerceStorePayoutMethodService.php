<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Models\FoodStorePayoutMethod;
use Modules\FoodDelivery\Models\FoodStorePayoutMethodField;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStorePayoutInfo;

/**
 * @group Ecommerce-Service-Store-Payout-Method
 *
 * Manages store payout method selection, field values, and payout snapshots.
 * Reuses Food's payout method/field definitions directly (they carry no
 * Food-specific coupling) — only the selected method + values are ecommerce-owned.
 */
class EcommerceStorePayoutMethodService
{
    /**
     * Active payout methods with their input field definitions.
     *
     * @return Collection<int, FoodStorePayoutMethod>
     */
    public function activeMethodsWithFields(): Collection
    {
        return FoodStorePayoutMethod::query()
            ->where('active', true)
            ->with('fields')
            ->orderBy('method_name')
            ->get();
    }

    /**
     * Payload of methods, fields, and saved values for the store portal payout form.
     *
     * @return array<string, mixed>
     */
    public function storePortalPayload(EcommerceStore $store): array
    {
        $methods = $this->activeMethodsWithFields();
        $savedByMethod = $this->savedValuesByMethod($store);

        return [
            'methods' => $methods->map(function (FoodStorePayoutMethod $method) use ($savedByMethod) {
                return [
                    'id' => $method->id,
                    'method_name' => $method->method_name,
                    'fields' => $method->fields->map(fn (FoodStorePayoutMethodField $field) => [
                        'id' => $field->id,
                        'input_field_name' => $field->input_field_name,
                        'placeholder' => $field->placeholder,
                        'is_required' => $field->is_required,
                        'input_field_type' => $field->input_field_type,
                        'value' => $savedByMethod[$method->id][$field->input_field_name] ?? '',
                    ])->values()->all(),
                ];
            })->values()->all(),
            'food_store_payout_method_id' => $store->food_store_payout_method_id,
        ];
    }

    /**
     * Validate and save payout method field values for a store.
     *
     * @param  array<string, mixed>  $fieldValues
     */
    public function validateAndSave(EcommerceStore $store, int $methodId, array $fieldValues): EcommerceStore
    {
        $method = FoodStorePayoutMethod::query()
            ->where('active', true)
            ->with('fields')
            ->findOrFail($methodId);

        $errors = [];

        foreach ($method->fields as $field) {
            $value = trim((string) ($fieldValues[$field->input_field_name] ?? ''));

            if ($field->is_required && $value === '') {
                $errors[$field->input_field_name] = 'This field is required.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($method->fields as $field) {
            $value = trim((string) ($fieldValues[$field->input_field_name] ?? ''));

            EcommerceStorePayoutInfo::query()->updateOrCreate(
                [
                    'ecommerce_store_id' => $store->id,
                    'food_store_payout_method_id' => $method->id,
                    'food_store_payout_method_field_id' => $field->id,
                ],
                ['value' => $value !== '' ? $value : null]
            );
        }

        $store->update(['food_store_payout_method_id' => $method->id]);

        return $store->fresh(['payoutMethod', 'payoutInfos.field']);
    }

    /**
     * Whether the store's selected payout method has all required fields filled.
     */
    public function storeHasValidPayoutAccount(EcommerceStore $store): bool
    {
        if (! $store->food_store_payout_method_id) {
            return false;
        }

        $method = FoodStorePayoutMethod::query()
            ->where('active', true)
            ->with('fields')
            ->find($store->food_store_payout_method_id);

        if (! $method) {
            return false;
        }

        $values = $this->valuesForMethod($store, $method->id);

        foreach ($method->fields as $field) {
            if (! $field->is_required) {
                continue;
            }

            if (! filled($values[$field->input_field_name] ?? null)) {
                return false;
            }
        }

        return $method->fields->isNotEmpty();
    }

    /**
     * Snapshot of the store's payout method and field values for a payout batch.
     *
     * @return array<string, mixed>|null
     */
    public function buildSnapshot(EcommerceStore $store): ?array
    {
        if (! $store->food_store_payout_method_id) {
            return null;
        }

        $method = FoodStorePayoutMethod::query()
            ->with('fields')
            ->find($store->food_store_payout_method_id);

        if (! $method) {
            return null;
        }

        $values = $this->valuesForMethod($store, $method->id);

        return [
            'method_id' => $method->id,
            'method_name' => $method->method_name,
            'fields' => $method->fields->map(fn (FoodStorePayoutMethodField $field) => [
                'name' => $field->input_field_name,
                'label' => str_replace('_', ' ', ucfirst($field->input_field_name)),
                'value' => $values[$field->input_field_name] ?? '',
            ])->values()->all(),
        ];
    }

    /**
     * Saved field name => value map for a store payout method.
     *
     * @return array<string, string>
     */
    public function valuesForMethod(EcommerceStore $store, int $methodId): array
    {
        return EcommerceStorePayoutInfo::query()
            ->where('ecommerce_store_id', $store->id)
            ->where('food_store_payout_method_id', $methodId)
            ->with('field:id,input_field_name')
            ->get()
            ->mapWithKeys(fn (EcommerceStorePayoutInfo $info) => [
                $info->field?->input_field_name => (string) ($info->value ?? ''),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function savedValuesByMethod(EcommerceStore $store): array
    {
        $grouped = [];

        EcommerceStorePayoutInfo::query()
            ->where('ecommerce_store_id', $store->id)
            ->with('field:id,input_field_name,food_store_payout_method_id')
            ->get()
            ->each(function (EcommerceStorePayoutInfo $info) use (&$grouped) {
                $methodId = $info->food_store_payout_method_id;
                $fieldName = $info->field?->input_field_name;

                if (! $fieldName) {
                    return;
                }

                $grouped[$methodId][$fieldName] = (string) ($info->value ?? '');
            });

        return $grouped;
    }
}
