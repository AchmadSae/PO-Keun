<?php

namespace App\Domain\Core\Customer\Http\Controllers\Api\V1;

use App\Domain\Core\Customer\Http\Requests\CrmCampaignRequest;
use App\Domain\Core\Customer\Http\Resources\CrmCampaignLogResource;
use App\Domain\Core\Customer\Http\Resources\CrmCampaignResource;
use App\Domain\Core\Customer\Models\CustomerCampaign;
use App\Domain\Core\Customer\Models\CustomerCampaignLog;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Customer\Services\CrmAutomationService;
use App\Domain\Core\Sales\Models\Transaction;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CrmCampaignController extends Controller
{
    public function __construct(private readonly CrmAutomationService $crm) {}

    /** Daftar kampanye */
    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->page(CustomerCampaign::query()->with('creator:id,name')->orderByDesc('created_at'), $request);
    }

    /** Daftar pengingat dan kampanye, yang terakhir diproses lebih dulu */
    public function reminders(Request $request): AnonymousResourceCollection
    {
        return $this->page($this->crm->reminderCampaignsQuery()->setEagerLoads([])->with('creator:id,name'), $request);
    }

    /** Pilihan sasaran kampanye */
    public function audienceOptions(): JsonResponse
    {
        return response()->json(['data' => $this->crm->audienceOptions()]);
    }

    /** Buat kampanye, dan langsung diproses kecuali disimpan sebagai draft */
    public function store(CrmCampaignRequest $request): JsonResponse
    {
        $campaign = $this->crm->createCampaign($request->validated(), $request->user()->id);
        if (! $request->boolean('save_as_draft')) {
            $campaign = $this->crm->processCampaign($campaign);
        }

        return $this->detail($campaign)->response()->setStatusCode(201);
    }

    /** Detail kampanye */
    public function show(CustomerCampaign $crmCampaign): CrmCampaignResource
    {
        return $this->detail($crmCampaign);
    }

    /** Ubah kampanye */
    public function update(CrmCampaignRequest $request, CustomerCampaign $crmCampaign): CrmCampaignResource
    {
        return $this->detail($this->crm->updateCampaign($crmCampaign, $request->validated()));
    }

    /** Hapus kampanye */
    public function destroy(CustomerCampaign $crmCampaign): Response
    {
        $crmCampaign->delete();

        return response()->noContent();
    }

    /** Proses kampanye: buat ulang pesan untuk sasarannya */
    public function process(CustomerCampaign $crmCampaign): CrmCampaignResource
    {
        return $this->detail($this->crm->processCampaign($crmCampaign));
    }

    /** Batalkan kampanye */
    public function cancel(CustomerCampaign $crmCampaign): CrmCampaignResource
    {
        return $this->detail($this->crm->cancelCampaign($crmCampaign));
    }

    /** Pesan satu kampanye */
    public function logs(Request $request, CustomerCampaign $crmCampaign): AnonymousResourceCollection
    {
        return Pagination::collection($crmCampaign->logs()->getQuery()->with('customer:id,name,no_telp')->orderBy('id'), $request, CrmCampaignLogResource::class);
    }

    /** Tandai pesan sudah dikirim */
    public function markSent(CustomerCampaignLog $log): CrmCampaignLogResource
    {
        return new CrmCampaignLogResource($this->crm->markLog($log, CustomerCampaignLog::STATUS_SENT));
    }

    /** Lewati pesan */
    public function skip(CustomerCampaignLog $log): CrmCampaignLogResource
    {
        return new CrmCampaignLogResource($this->crm->markLog($log, CustomerCampaignLog::STATUS_SKIPPED));
    }

    /** Bagikan invoice transaksi lewat WhatsApp */
    public function shareTransaction(Request $request, Transaction $transaction): JsonResponse
    {
        return $this->detail($this->crm->createInvoiceShareCampaignForTransaction($transaction, $request->user()->id))->response()->setStatusCode(201);
    }

    /** Bagikan tagihan piutang lewat WhatsApp */
    public function shareReceivable(Request $request, Receivable $receivable): JsonResponse
    {
        return $this->detail($this->crm->createInvoiceShareCampaignForReceivable($receivable, $request->user()->id))->response()->setStatusCode(201);
    }

    private function page(Builder $campaigns, Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:promo_broadcast,invoice_share,due_date_reminder,repeat_order_reminder'],
            'status' => ['nullable', 'in:draft,ready,processed,cancelled'],
        ]);

        return Pagination::collection(
            $campaigns->withCount('logs')
                ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->orderByDesc('id'),
            $request,
            CrmCampaignResource::class
        );
    }

    private function detail(CustomerCampaign $campaign): CrmCampaignResource
    {
        return new CrmCampaignResource($campaign->load('creator:id,name')->loadCount('logs'));
    }
}
