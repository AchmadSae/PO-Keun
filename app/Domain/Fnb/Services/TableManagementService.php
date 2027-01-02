<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Repositories\TableSessionRepository;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Dashboard management of F&B tables and their QR codes (P6-11). A table belongs to the
 * current outlet (BelongsToOutlet); its QR encodes the public order page of this tenant.
 */
class TableManagementService
{
    public const QR_FORMATS = ['svg', 'png'];

    public function __construct(
        private readonly TableSessionRepository $sessionRepository,
        private readonly AuditLogService $auditLogService
    ) {}

    /** @param array{name: string, capacity?: int|null, location?: string|null} $data */
    public function create(array $data): Table
    {
        $table = Table::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'capacity' => $data['capacity'] ?? null,
            'location' => $data['location'] ?? null,
            'qr_uuid' => (string) Str::uuid(),
            'status' => Table::STATUS_AVAILABLE,
        ]);
        $this->audit('table.created', $table, 'Meja dibuat.', after: $this->snapshot($table));

        return $table;
    }

    /** @param array{name: string, capacity?: int|null, location?: string|null} $data */
    public function update(Table $table, array $data): Table
    {
        $before = $this->snapshot($table);
        $table->update([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'capacity' => $data['capacity'] ?? null,
            'location' => $data['location'] ?? null,
        ]);

        $this->audit('table.updated', $table, 'Meja diperbarui.', $before, $this->snapshot($table));

        return $table;
    }

    /** Refused while a guest still has an open session at the table (decision on P6-11). */
    public function deactivate(Table $table): Table
    {
        if ($this->hasOpenSession($table)) {
            throw ValidationException::withMessages([
                'table' => 'Meja masih punya sesi pesanan yang terbuka. Tutup sesinya dulu.',
            ]);
        }

        $table->update(['status' => Table::STATUS_INACTIVE]);

        $this->audit('table.deactivated', $table, 'Meja dinonaktifkan.');

        return $table;
    }

    public function activate(Table $table): Table
    {
        $table->update(['status' => Table::STATUS_AVAILABLE]);

        $this->audit('table.activated', $table, 'Meja diaktifkan.');

        return $table;
    }

    /** A new QR; the printed one stops opening sessions. A session already open keeps going. */
    public function regenerateQr(Table $table): Table
    {
        $table->update(['qr_uuid' => (string) Str::uuid()]);

        $this->audit('table.qr_regenerated', $table, 'QR meja dibuat ulang; QR lama tidak berlaku.');

        return $table;
    }

    public function hasOpenSession(Table $table): bool
    {
        return $this->sessionRepository->activeForTable($table->id) !== null;
    }

    public function orderUrl(Table $table): string
    {
        return route('fnb.qr.page', $table->qr_uuid);
    }

    public function qrImage(Table $table, string $format, int $size): string
    {
        $url = $this->orderUrl($table);

        if ($format === 'png') {
            return (new Writer(new GDLibRenderer($size)))->writeString($url);
        }

        return (new Writer(new ImageRenderer(new RendererStyle($size), new SvgImageBackEnd)))->writeString($url);
    }

    /**
     * @scramble-return array{id: int, outlet_id: int, name: string, capacity: int, location: string|null, status: string, is_active: bool, qr_uuid: string, order_url: string, has_open_session: bool}
     */
    public function payload(Table $table): array
    {
        return [
            'id' => $table->id,
            'outlet_id' => $table->outlet_id,
            'name' => $table->name,
            'capacity' => $table->capacity,
            'location' => $table->location,
            'status' => $table->status,
            'is_active' => $table->isActive(),
            'qr_uuid' => $table->qr_uuid,
            'order_url' => $this->orderUrl($table),
            'has_open_session' => $this->hasOpenSession($table),
        ];
    }

    private function snapshot(Table $table): array
    {
        return $table->only(['name', 'capacity', 'location', 'status']);
    }

    private function audit(string $event, Table $table, string $description, ?array $before = null, ?array $after = null): void
    {
        $this->auditLogService->log(event: $event, module: 'tables', auditable: $table, description: $description, before: $before, after: $after);
    }
}
