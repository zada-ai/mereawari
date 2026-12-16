<?php

namespace Modules\WhatsApp\Config;

class Settings
{
    public const CATEGORY = 'whatsapp_settings';

    /**
     * @return array<string, array{field: string, value: string, option_value?: string|null}>
     */
    public static function definitions(): array
    {
        return [
            'whatsapp-addon' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }
}
