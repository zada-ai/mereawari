<?php

namespace Tests\Unit;

use App\Base\Constants\Setting\Settings;
use App\Base\Services\Setting\NavigationOptionsValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NavigationOptionsValidatorTest extends TestCase
{
    /** All three navigation options enabled. */
    public function test_counts_all_three_enabled(): void
    {
        $values = [
            Settings::ENABLE_IN_APP_NAVIGATION => '1',
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '1',
            Settings::ENABLE_VASE_MAP => '1',
        ];

        $this->assertSame(3, NavigationOptionsValidator::countEnabled($values));
    }

    #[DataProvider('singleOptionProvider')]
    public function test_only_one_option_enabled(array $values, int $expectedCount): void
    {
        $this->assertSame($expectedCount, NavigationOptionsValidator::countEnabled($values));
    }

    public static function singleOptionProvider(): array
    {
        return [
            'only in-app' => [[
                Settings::ENABLE_IN_APP_NAVIGATION => '1',
                Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '0',
                Settings::ENABLE_VASE_MAP => '0',
            ], 1],
            'only google maps' => [[
                Settings::ENABLE_IN_APP_NAVIGATION => '0',
                Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '1',
                Settings::ENABLE_VASE_MAP => '0',
            ], 1],
            'only waze' => [[
                Settings::ENABLE_IN_APP_NAVIGATION => '0',
                Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '0',
                Settings::ENABLE_VASE_MAP => '1',
            ], 1],
            'in-app + google maps' => [[
                Settings::ENABLE_IN_APP_NAVIGATION => '1',
                Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '1',
                Settings::ENABLE_VASE_MAP => '0',
            ], 2],
            'in-app + waze' => [[
                Settings::ENABLE_IN_APP_NAVIGATION => '1',
                Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '0',
                Settings::ENABLE_VASE_MAP => '1',
            ], 2],
            'google maps + waze' => [[
                Settings::ENABLE_IN_APP_NAVIGATION => '0',
                Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '1',
                Settings::ENABLE_VASE_MAP => '1',
            ], 2],
        ];
    }

    /** Backend validation rejects turning off the last remaining enabled option. */
    public function test_rejects_disabling_the_last_remaining_option(): void
    {
        $current = [
            Settings::ENABLE_IN_APP_NAVIGATION => '1',
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '0',
            Settings::ENABLE_VASE_MAP => '0',
        ];

        $this->assertTrue(
            NavigationOptionsValidator::wouldDisableAllOptions($current, Settings::ENABLE_IN_APP_NAVIGATION, '0')
        );
    }

    /** Disabling one of two currently-enabled options is allowed. */
    public function test_allows_disabling_when_another_option_remains_enabled(): void
    {
        $current = [
            Settings::ENABLE_IN_APP_NAVIGATION => '1',
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '1',
            Settings::ENABLE_VASE_MAP => '0',
        ];

        $this->assertFalse(
            NavigationOptionsValidator::wouldDisableAllOptions($current, Settings::ENABLE_IN_APP_NAVIGATION, '0')
        );
    }

    /** A non-navigation setting is never blocked by this validator. */
    public function test_non_navigation_key_is_never_blocked(): void
    {
        $current = [
            Settings::ENABLE_IN_APP_NAVIGATION => '0',
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '0',
            Settings::ENABLE_VASE_MAP => '0',
        ];

        $this->assertFalse(
            NavigationOptionsValidator::wouldDisableAllOptions($current, 'show_ride_otp_feature', '0')
        );
    }

    /** Backend validation rejects a full-form payload that disables all three at once. */
    public function test_rejects_a_payload_that_disables_all_three(): void
    {
        $current = [
            Settings::ENABLE_IN_APP_NAVIGATION => '1',
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '1',
            Settings::ENABLE_VASE_MAP => '1',
        ];
        $incoming = [
            Settings::ENABLE_IN_APP_NAVIGATION => '0',
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '0',
            Settings::ENABLE_VASE_MAP => '0',
        ];

        $this->assertTrue(
            NavigationOptionsValidator::wouldPayloadDisableAllOptions($current, $incoming)
        );
    }

    /** A payload that leaves at least one option enabled is accepted. */
    public function test_allows_a_payload_that_leaves_one_option_enabled(): void
    {
        $current = [
            Settings::ENABLE_IN_APP_NAVIGATION => '1',
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '1',
            Settings::ENABLE_VASE_MAP => '1',
        ];
        $incoming = [
            Settings::ENABLE_IN_APP_NAVIGATION => '0',
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '0',
        ];

        $this->assertFalse(
            NavigationOptionsValidator::wouldPayloadDisableAllOptions($current, $incoming)
        );
    }

    /** Legacy/existing installs: a missing (not-yet-seeded) value is treated as enabled. */
    public function test_missing_value_is_treated_as_enabled_for_safe_legacy_defaults(): void
    {
        $this->assertTrue(NavigationOptionsValidator::isEnabled(null));
        $this->assertSame(1, NavigationOptionsValidator::countEnabled([
            Settings::ENABLE_IN_APP_NAVIGATION => null,
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '0',
            Settings::ENABLE_VASE_MAP => '0',
        ]));
    }
}
