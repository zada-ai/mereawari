<?php

namespace Modules\WhatsApp\DTOs;

class ActionResult
{
    /**
     * @param  array<string, mixed>  $variables
     * @param  list<string>  $replies
     * @param  array<string, mixed>|null  $interactive  e.g. ['kind'=>'list'|'buttons', ...]
     */
    public function __construct(
        public readonly bool $ok = true,
        public readonly ?string $nextStepKey = null,
        public readonly ?string $switchFlow = null,
        public readonly array $variables = [],
        public readonly array $replies = [],
        public readonly bool $endSession = false,
        public readonly ?string $error = null,
        public readonly ?array $interactive = null,
    ) {}

    public static function ok(?string $nextStepKey = null, array $replies = [], array $variables = [], ?array $interactive = null): self
    {
        return new self(ok: true, nextStepKey: $nextStepKey, replies: $replies, variables: $variables, interactive: $interactive);
    }

    public static function fail(string $error, array $replies = []): self
    {
        return new self(ok: false, replies: $replies, error: $error);
    }
}
