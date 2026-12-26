<?php

namespace App\Domain\Platform\Audit;

/**
 * Who is doing the current work (P6-05). A console command run by an operator sets it once
 * (`--operator=<email>`); every audit event recorded afterwards, also by the services the command calls,
 * is attributed to that operator instead of the generic `cli`/`system`. Scheduled runs never set it, so
 * their events stay `system`. One instance per application (container singleton), never static state.
 */
class OperatorContext
{
    /** @var array{type: string, id: string}|null */
    private ?array $actor = null;

    public function set(string $type, string $id): void
    {
        $this->actor = ['type' => $type, 'id' => mb_substr($id, 0, 64)];
    }

    /** @return array{type: string, id: string}|null */
    public function actor(): ?array
    {
        return $this->actor;
    }

    /** `user@host` of the process owner: the best identity a terminal session has. */
    public static function osIdentity(): string
    {
        $user = getenv('USER') ?: getenv('USERNAME') ?: (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? null) : null) ?: 'unknown';

        return mb_substr($user.'@'.(gethostname() ?: 'unknown'), 0, 64);
    }
}
