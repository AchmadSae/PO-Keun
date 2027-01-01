<?php

namespace App\Domain\Fnb\Http\Controllers\Api\V1;

use App\Domain\Fnb\Http\Requests\TableRequest;
use App\Domain\Fnb\Http\Resources\TableResource;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\TableManagementService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Tables of the current outlet; the QR image is served by the dashboard's TableController. */
class TableController extends Controller
{
    public function __construct(private readonly TableManagementService $tables) {}

    /** Daftar meja di outlet aktif */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'active' => ['nullable', 'boolean']]);

        return Pagination::collection(
            Table::query()
                ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('name', 'ilike', "%{$search}%"))
                ->when(isset($filters['active']), fn ($query) => $query->where('status', $request->boolean('active') ? '!=' : '=', Table::STATUS_INACTIVE))
                ->orderBy('name')->orderBy('id'),
            $request,
            TableResource::class
        );
    }

    /** Tambah meja dengan QR baru */
    public function store(TableRequest $request): JsonResponse
    {
        return (new TableResource($this->tables->create($request->validated())))->response()->setStatusCode(201);
    }

    /** Ubah nama, kapasitas, dan lokasi meja */
    public function update(TableRequest $request, Table $table): TableResource
    {
        return new TableResource($this->tables->update($table, $request->validated()));
    }

    /** Nonaktifkan meja */
    public function deactivate(Table $table): TableResource
    {
        return new TableResource($this->tables->deactivate($table));
    }

    /** Aktifkan kembali meja */
    public function activate(Table $table): TableResource
    {
        return new TableResource($this->tables->activate($table));
    }

    /** Buat QR baru untuk meja */
    public function regenerateQr(Table $table): TableResource
    {
        return new TableResource($this->tables->regenerateQr($table));
    }
}
