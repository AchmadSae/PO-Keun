<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Audit\AuditRedactor;
use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Domain\Platform\Models\PlatformUser;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only view of the platform audit log (P6-05), central database only. Every signed-in
 * operator sees every event (there are no operator roles yet). Context is redacted again on read
 * so rows written before redaction existed never show a secret.
 */
class PlatformAuditController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'event' => ['nullable', 'string', 'max:96'],
            'tenant' => ['nullable', 'string', 'max:30'],
            'actor' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = PlatformAuditEvent::query()
            ->when($filters['event'] ?? null, fn ($q, $event) => $q->where('event', $event))
            ->when($filters['tenant'] ?? null, fn ($q, $tenant) => $q->where('tenant_id', $tenant))
            ->when($filters['actor'] ?? null, fn ($q, $actor) => $q->where(fn ($q) => $q
                ->where('actor_id', 'ilike', '%'.addcslashes($actor, '%_\\').'%')
                ->orWhereIn('actor_id', PlatformUser::query()->where('email', 'ilike', '%'.addcslashes($actor, '%_\\').'%')->pluck('id')->map(fn ($id) => (string) $id)->all())))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<', Carbon::parse($to)->addDay()->startOfDay()));

        $events = $query->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();

        $operators = PlatformUser::query()
            ->whereIn('id', $events->getCollection()->where('actor_type', 'platform_user')->pluck('actor_id')->unique()->all())
            ->pluck('email', 'id');

        $events->through(fn (PlatformAuditEvent $event) => [
            'id' => $event->id,
            'event' => $event->event,
            'actor' => $this->actorLabel($event, $operators),
            'tenant_id' => $event->tenant_id,
            'context' => AuditRedactor::redact($event->context ?? []),
            'ip_address' => $event->ip_address,
            'created_at' => $event->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Platform/Audit', [
            'events' => $events,
            'filters' => [
                'event' => $filters['event'] ?? '',
                'tenant' => $filters['tenant'] ?? '',
                'actor' => $filters['actor'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
            'eventNames' => PlatformAuditEvent::query()->distinct()->orderBy('event')->limit(300)->pluck('event'),
        ]);
    }

    private function actorLabel(PlatformAuditEvent $event, $operators): string
    {
        return match ($event->actor_type) {
            'platform_user' => ($operators[(int) $event->actor_id] ?? 'operator #'.$event->actor_id).' (operator)',
            'cli' => 'CLI '.($event->actor_id ?? ''),
            'guest' => 'tamu',
            default => $event->actor_type ?? 'sistem',
        };
    }
}
