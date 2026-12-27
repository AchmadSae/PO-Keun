<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Fnb\Http\Requests\TableRequest;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\TableManagementService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Tables and their QR codes (P6-11). JSON only for now: the dashboard pages come with the
 * UI integration (Phase 7). Route-model binding is scoped to the current outlet
 * (ADR-0004), so another outlet's table is a 404.
 */
class TableController extends Controller
{
    public function __construct(
        private readonly TableManagementService $tables,
        private readonly AuditLogService $auditLogService
    ) {}

    /**
     * Daftar meja di outlet aktif, beserta URL order dan status sesi.
     */
    public function index(): JsonResponse
    {
        $tables = Table::query()->orderBy('name')->get();

        return response()->json([
            'tables' => $tables->map(fn (Table $table) => $this->tables->payload($table))->values(),
        ]);
    }

    /**
     * Buat meja baru di outlet aktif dengan QR baru.
     */
    public function store(TableRequest $request): JsonResponse
    {
        $table = $this->tables->create($request->validated());

        $this->audit('table.created', $table, 'Meja dibuat.', after: $this->snapshot($table));

        return response()->json(['table' => $this->tables->payload($table)], 201);
    }

    /**
     * Ubah nama, kapasitas, dan lokasi meja.
     */
    public function update(TableRequest $request, Table $table): JsonResponse
    {
        $before = $this->snapshot($table);
        $this->tables->update($table, $request->validated());

        $this->audit('table.updated', $table, 'Meja diperbarui.', $before, $this->snapshot($table));

        return response()->json(['table' => $this->tables->payload($table)]);
    }

    /**
     * Nonaktifkan meja; ditolak selama masih ada sesi terbuka.
     */
    public function deactivate(Table $table): JsonResponse
    {
        $this->tables->deactivate($table);
        $this->audit('table.deactivated', $table, 'Meja dinonaktifkan.');

        return response()->json(['table' => $this->tables->payload($table)]);
    }

    /**
     * Aktifkan kembali meja yang dinonaktifkan.
     */
    public function activate(Table $table): JsonResponse
    {
        $this->tables->activate($table);
        $this->audit('table.activated', $table, 'Meja diaktifkan.');

        return response()->json(['table' => $this->tables->payload($table)]);
    }

    /**
     * Buat QR baru untuk meja; QR lama tidak berlaku.
     */
    public function regenerateQr(Table $table): JsonResponse
    {
        $this->tables->regenerateQr($table);
        $this->audit('table.qr_regenerated', $table, 'QR meja dibuat ulang; QR lama tidak berlaku.');

        return response()->json(['table' => $this->tables->payload($table)]);
    }

    /**
     * Unduh gambar QR meja (SVG atau PNG).
     */
    public function qr(Request $request, Table $table): Response
    {
        $validated = $request->validate([
            'format' => ['nullable', Rule::in(TableManagementService::QR_FORMATS)],
            'size' => ['nullable', 'integer', 'min:100', 'max:2000'],
        ]);
        $format = $validated['format'] ?? 'svg';

        return response($this->tables->qrImage($table, $format, (int) ($validated['size'] ?? 400)), 200, [
            'Content-Type' => $format === 'png' ? 'image/png' : 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="qr-'.($table->slug ?: $table->id).'.'.$format.'"',
        ]);
    }

    private function snapshot(Table $table): array
    {
        return $table->only(['name', 'capacity', 'location', 'status']);
    }

    private function audit(string $event, Table $table, string $description, ?array $before = null, ?array $after = null): void
    {
        $this->auditLogService->log(
            event: $event,
            module: 'tables',
            auditable: $table,
            description: $description,
            before: $before,
            after: $after,
        );
    }
}
