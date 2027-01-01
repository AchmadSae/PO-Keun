<?php

namespace App\Domain\Core\Customer\Http\Controllers;

use App\Domain\Core\Customer\Http\Requests\CrmCampaignRequest;
use App\Domain\Core\Customer\Models\CustomerCampaign;
use App\Domain\Core\Customer\Models\CustomerCampaignLog;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Customer\Services\CrmAutomationService;
use App\Domain\Core\Sales\Models\Transaction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CrmCampaignController extends Controller
{
    public function __construct(
        private readonly CrmAutomationService $crmAutomationService
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'type' => $request->input('type'),
            'status' => $request->input('status'),
        ];

        $campaigns = CustomerCampaign::query()
            ->with(['creator:id,name'])
            ->withCount('logs')
            ->when($filters['type'], fn ($query, $type) => $query->where('type', $type))
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Dashboard/CrmCampaigns/Index', [
            'campaigns' => $campaigns,
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return Inertia::render('Dashboard/CrmCampaigns/Create', [
            'campaign' => null,
            'audienceOptions' => $this->crmAutomationService->audienceOptions(),
        ]);
    }

    public function store(CrmCampaignRequest $request)
    {
        $validated = $request->validated();
        $campaign = $this->crmAutomationService->createCampaign($validated, $request->user()->id);

        if (! $request->boolean('save_as_draft')) {
            $campaign = $this->crmAutomationService->processCampaign($campaign);
        }

        return redirect()
            ->route('crm-campaigns.show', $campaign)
            ->with('success', 'Campaign CRM berhasil dibuat.');
    }

    public function show(CustomerCampaign $crmCampaign)
    {
        $crmCampaign->load([
            'creator:id,name',
            'logs.customer:id,name,no_telp',
            'logs.transaction:id,invoice',
            'logs.receivable:id,invoice,due_date',
        ]);

        return Inertia::render('Dashboard/CrmCampaigns/Show', [
            'campaign' => $crmCampaign,
        ]);
    }

    public function edit(CustomerCampaign $crmCampaign)
    {
        return Inertia::render('Dashboard/CrmCampaigns/Edit', [
            'campaign' => $crmCampaign,
            'audienceOptions' => $this->crmAutomationService->audienceOptions(),
        ]);
    }

    public function update(CrmCampaignRequest $request, CustomerCampaign $crmCampaign)
    {
        $validated = $request->validated();
        $crmCampaign = $this->crmAutomationService->updateCampaign($crmCampaign, $validated);

        return redirect()
            ->route('crm-campaigns.show', $crmCampaign)
            ->with('success', 'Campaign CRM berhasil diperbarui.');
    }

    public function destroy(CustomerCampaign $crmCampaign)
    {
        $crmCampaign->delete();

        return redirect()
            ->route('crm-campaigns.index')
            ->with('success', 'Campaign CRM berhasil dihapus.');
    }

    public function process(CustomerCampaign $crmCampaign)
    {
        $crmCampaign = $this->crmAutomationService->processCampaign($crmCampaign);

        return redirect()
            ->route('crm-campaigns.show', $crmCampaign)
            ->with('success', 'Campaign berhasil diproses ke audience.');
    }

    public function cancel(CustomerCampaign $crmCampaign)
    {
        $crmCampaign = $this->crmAutomationService->cancelCampaign($crmCampaign);

        return redirect()
            ->route('crm-campaigns.show', $crmCampaign)
            ->with('success', 'Campaign dibatalkan.');
    }

    public function markLogSent(CustomerCampaignLog $log)
    {
        $this->crmAutomationService->markLog($log, CustomerCampaignLog::STATUS_SENT);

        return back()->with('success', 'Log campaign ditandai sebagai terkirim.');
    }

    public function markLogSkipped(CustomerCampaignLog $log)
    {
        $this->crmAutomationService->markLog($log, CustomerCampaignLog::STATUS_SKIPPED);

        return back()->with('success', 'Log campaign dilewati.');
    }

    public function shareTransaction(Transaction $transaction, Request $request)
    {
        $campaign = $this->crmAutomationService->createInvoiceShareCampaignForTransaction($transaction, $request->user()->id);

        return redirect()
            ->route('crm-campaigns.show', $campaign)
            ->with('success', 'Campaign share invoice transaksi berhasil dibuat.');
    }

    public function shareReceivable(Receivable $receivable, Request $request)
    {
        $campaign = $this->crmAutomationService->createInvoiceShareCampaignForReceivable($receivable, $request->user()->id);

        return redirect()
            ->route('crm-campaigns.show', $campaign)
            ->with('success', 'Campaign share piutang berhasil dibuat.');
    }
}
