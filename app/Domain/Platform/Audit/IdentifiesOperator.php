<?php

namespace App\Domain\Platform\Audit;

use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Domain\Platform\Models\PlatformUser;

/**
 * For operator commands that change state (P6-05). Add `{--operator= : Email of the platform operator running this}`
 * to the signature and call `identifyOperator()` first in handle(). With the option, every audit event of the
 * run belongs to that active operator account; without it, to `cli` as `user@host` of the terminal.
 */
trait IdentifiesOperator
{
    /** @return bool false when --operator names no active operator (an error was printed; stop) */
    protected function identifyOperator(): bool
    {
        $context = app(OperatorContext::class);
        $email = $this->option('operator');

        if (blank($email)) {
            $context->set('cli', OperatorContext::osIdentity());

            return true;
        }

        $operator = PlatformUser::query()->where('email', $email)->where('status', 'active')->first();

        if (! $operator) {
            $this->error("No active platform operator with email {$email}.");

            return false;
        }

        $context->set('platform_user', (string) $operator->id);

        return true;
    }

    /** Record an operator action; the actor comes from identifyOperator(). */
    protected function audit(string $event, ?string $tenantId = null, array $context = []): void
    {
        PlatformAuditEvent::record($event, $tenantId, [...$context, 'via' => 'cli']);
    }
}
