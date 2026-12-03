<?php

namespace App\Http\Controllers\reports;

use App\Http\Controllers\Controller;
use App\Models\Challan;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PaymentHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PaymentReportController extends Controller
{
    use ResolvesReportPerPage;

    public function index(Request $request)
    {
        $report = $this->buildReport($request);
        $allRows = $report['rows'];
        $summary = $report['summary'];

        $perPage = $this->resolveReportPerPage($request, $allRows->count());
        $currentPage = max(1, (int) $request->get('page', 1));
        $pageItems = $allRows->forPage($currentPage, $perPage)->values();
        $lastPage = max(1, (int) ceil($allRows->count() / $perPage));

        return response()->json([
            'success' => true,
            'data' => [
                'rows' => $pageItems,
                'summary' => $summary,
                'pagination' => [
                    'current_page' => $currentPage,
                    'per_page' => $perPage,
                    'total' => $allRows->count(),
                    'last_page' => $lastPage,
                ],
            ],
        ]);
    }

    public function pdf(Request $request)
    {
        $pdfRequest = clone $request;
        $pdfRequest->replace(array_merge($request->query(), [
            'status' => 'unpaid',
            'method' => 'all',
        ]));

        $report = $this->buildReport($pdfRequest);
        $rows = $report['rows'];
        $summary = $report['summary'];

        $partyGroups = $rows
            ->groupBy(fn ($row) => $row['party_id'] ?? 0)
            ->map(function ($items) {
                $first = $items->first();

                return [
                    'party_id' => $first['party_id'] ?? null,
                    'party_name' => $first['party_name'] ?? '-',
                    'invoice_count' => $items->count(),
                    'total_amount' => round((float) $items->sum('amount'), 2),
                    'invoices' => $items->values()->all(),
                ];
            })
            ->sortByDesc('total_amount')
            ->values()
            ->all();

        $pdf = Pdf::loadView('pdf.payment-report', [
            'partyGroups' => $partyGroups,
            'summary' => $summary,
            'filters' => [
                'party' => $pdfRequest->get('party_id') ? Party::find($pdfRequest->get('party_id'))?->party_name : null,
                'search' => $pdfRequest->get('search'),
                'date_from' => $pdfRequest->get('date_from'),
                'date_to' => $pdfRequest->get('date_to'),
            ],
            'generatedAt' => now()->format('d/m/Y h:i A'),
        ])->setPaper('a4', 'landscape');

        $filename = 'party-wise-unpaid-report-'.now()->format('Y-m-d').'.pdf';

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    private function buildReport(Request $request): array
    {
        $partyId = $request->get('party_id');
        $method = $request->get('method');
        $status = $request->get('status');
        $search = $request->get('search');
        $dateFrom = $request->get('date_from');
        $dateTo = $request->get('date_to');

        $includePayments = $status !== 'unpaid';
        $includeUnpaid = in_array($status, [null, '', 'all', 'unpaid'], true)
            && in_array($method, [null, '', 'all'], true);

        $paymentRows = collect();
        if ($includePayments) {
            $paymentQuery = PaymentHistory::query()
                ->with(['invoice.party'])
                ->orderByDesc('payment_date')
                ->orderByDesc('id');

            if ($partyId) {
                $paymentQuery->whereHas('invoice', fn ($q) => $q->where('party_id', $partyId));
            }

            if ($method && $method !== 'all') {
                $paymentQuery->where('payment_method', $method);
            }

            if ($status && $status !== 'all') {
                $paymentQuery->where('payment_status', $status);
            }

            if ($search) {
                $paymentQuery->where(function ($q) use ($search) {
                    $q->where('payment_history.payment_number', 'like', "%{$search}%")
                        ->orWhere('payment_history.reference_number', 'like', "%{$search}%")
                        ->orWhere('payment_history.notes', 'like', "%{$search}%")
                        ->orWhereHas('invoice', function ($iq) use ($search) {
                            $iq->where('invoices.invoice_number', 'like', "%{$search}%")
                                ->orWhereHas('party', function ($pq) use ($search) {
                                    $pq->where('party_name', 'like', "%{$search}%");
                                });
                        });
                });
            }

            if ($dateFrom) {
                $paymentQuery->where('payment_date', '>=', $dateFrom);
            }

            if ($dateTo) {
                $paymentQuery->where('payment_date', '<=', $dateTo);
            }

            $paymentRows = $paymentQuery->get()
                ->map(fn ($payment) => $this->mapPaymentRow($payment));
        }

        $unpaidRows = collect();
        if ($includeUnpaid) {
            $unpaidQuery = Invoice::query()
                ->with(['party'])
                ->whereDoesntHave('paymentHistory')
                ->orderByDesc('date')
                ->orderByDesc('id');

            if ($partyId) {
                $unpaidQuery->where('party_id', $partyId);
            }

            if ($search) {
                $unpaidQuery->where(function ($q) use ($search) {
                    $q->where('invoices.invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('party', function ($pq) use ($search) {
                            $pq->where('party_name', 'like', "%{$search}%");
                        });
                });
            }

            if ($dateFrom) {
                $unpaidQuery->where('date', '>=', $dateFrom);
            }

            if ($dateTo) {
                $unpaidQuery->where('date', '<=', $dateTo);
            }

            $unpaidRows = $unpaidQuery->get()
                ->map(fn ($invoice) => $this->mapUnpaidRow($invoice));
        }

        $allRows = $paymentRows
            ->concat($unpaidRows)
            ->sort(fn ($a, $b) => [($b['payment_date'] ?? ''), $b['id']] <=> [($a['payment_date'] ?? ''), $a['id']])
            ->values();

        $challanQuery = Challan::query()
            ->when($partyId, fn ($q) => $q->whereHas('product', fn ($pq) => $pq->where('party_id', $partyId)));

        $chalanPending = round((float) (clone $challanQuery)->where('status', 'pending')->sum('total_amount'), 2);
        $chalanDispatched = round((float) (clone $challanQuery)->where('status', 'dispatched')->sum('total_amount'), 2);
        $chalanDelivered = round((float) (clone $challanQuery)->where('status', 'delivered')->sum('total_amount'), 2);
        $chalanCancelled = round((float) (clone $challanQuery)->where('status', 'cancelled')->sum('total_amount'), 2);
        $chalanTotal = round($chalanPending + $chalanDispatched + $chalanDelivered + $chalanCancelled, 2);

        $paidTotal = round((float) PaymentHistory::query()
            ->when($partyId, fn ($q) => $q->whereHas('invoice', fn ($iq) => $iq->where('party_id', $partyId)))
            ->sum('amount'), 2);

        $summary = $this->buildSummary($paymentRows, $unpaidRows, $chalanTotal, $paidTotal, $chalanPending, $chalanDispatched, $chalanDelivered, $chalanCancelled);
        $summary['party_unpaid'] = $this->buildPartyUnpaid($unpaidRows);

        return ['rows' => $allRows, 'summary' => $summary];
    }

    private function mapPaymentRow(PaymentHistory $payment): array
    {
        return [
            'id' => $payment->id,
            'payment_number' => $payment->payment_number,
            'invoice_id' => $payment->invoice_id,
            'invoice_number' => $payment->invoice->invoice_number ?? '-',
            'party_id' => $payment->invoice->party_id ?? null,
            'party_name' => $payment->invoice->party->party_name ?? '-',
            'payment_date' => $payment->payment_date?->format('Y-m-d'),
            'amount' => $payment->amount,
            'payment_method' => $payment->payment_method,
            'reference_number' => $payment->reference_number,
            'notes' => $payment->notes,
            'payment_status' => $payment->payment_status,
            'invoice_status' => $payment->invoice->status ?? null,
            'customer_bank_name' => $payment->customer_bank_name,
            'user_bank_name' => $payment->user_bank_name,
            'reduce_amount' => $payment->reduce_amount,
            'reduce_note' => $payment->reduce_note,
            'attachment' => $payment->attachment
                ? route('attachments.payment', ['path' => basename($payment->attachment)])
                : null,
            'is_unpaid' => false,
        ];
    }

    private function mapUnpaidRow(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'payment_number' => null,
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'party_id' => $invoice->party_id,
            'party_name' => $invoice->party->party_name ?? '-',
            'payment_date' => $invoice->date?->format('Y-m-d'),
            'amount' => round((float) $invoice->total_amount - (float) $invoice->amount_paid, 2),
            'payment_method' => null,
            'reference_number' => null,
            'notes' => $invoice->notes,
            'payment_status' => 'unpaid',
            'invoice_status' => $invoice->status,
            'customer_bank_name' => null,
            'user_bank_name' => null,
            'reduce_amount' => null,
            'reduce_note' => null,
            'attachment' => null,
            'is_unpaid' => true,
        ];
    }

    private function buildSummary($payments, $unpaid, float $chalanTotal = 0, float $paidTotal = 0, float $chalanPending = 0, float $chalanDispatched = 0, float $chalanDelivered = 0, float $chalanCancelled = 0): array
    {
        $unpaidAmount = round($unpaid->sum('amount'), 2);
        $paymentAmount = round($payments->sum('amount'), 2);
        $totalReduce = round($payments->sum('reduce_amount'), 2);

        return [
            'total_payments' => $payments->count(),
            'total_amount' => $paymentAmount,
            'total_reduce' => $totalReduce,
            'chalan_total' => $chalanTotal,
            'chalan_pending' => $chalanPending,
            'chalan_dispatched' => $chalanDispatched,
            'chalan_delivered' => $chalanDelivered,
            'chalan_cancelled' => $chalanCancelled,
            'paid_total' => $paidTotal,
            'due_total' => max(0, round($chalanDispatched + $chalanDelivered - $paidTotal - $totalReduce, 2)),
            'unpaid_count' => $unpaid->count(),
            'unpaid_amount' => $unpaidAmount,
            'total_receivable' => round($paymentAmount + $unpaidAmount, 2),
            'cash_count' => $payments->where('payment_method', 'cash')->count(),
            'cash_amount' => round($payments->where('payment_method', 'cash')->sum('amount'), 2),
            'bank_transfer_count' => $payments->where('payment_method', 'bank_transfer')->count(),
            'bank_transfer_amount' => round($payments->where('payment_method', 'bank_transfer')->sum('amount'), 2),
            'cheque_count' => $payments->where('payment_method', 'cheque')->count(),
            'cheque_amount' => round($payments->where('payment_method', 'cheque')->sum('amount'), 2),
            'mobile_count' => $payments->where('payment_method', 'mobile')->count(),
            'mobile_amount' => round($payments->where('payment_method', 'mobile')->sum('amount'), 2),
            'paid_count' => $payments->where('payment_status', 'paid')->count(),
            'paid_amount' => round($payments->where('payment_status', 'paid')->sum('amount'), 2),
            'partial_count' => $payments->where('payment_status', 'partial')->count(),
            'partial_amount' => round($payments->where('payment_status', 'partial')->sum('amount'), 2),
            'due_count' => $payments->where('payment_status', 'due')->count(),
            'due_amount' => round($payments->where('payment_status', 'due')->sum('amount'), 2),
        ];
    }

    private function buildPartyUnpaid($unpaidRows): array
    {
        return $unpaidRows
            ->groupBy(fn ($row) => $row['party_id'] ?? 0)
            ->map(function ($rows) {
                $first = $rows->first();

                return [
                    'party_id' => $first['party_id'] ?? null,
                    'party_name' => $first['party_name'] ?? '-',
                    'unpaid_count' => $rows->count(),
                    'unpaid_amount' => round((float) $rows->sum('amount'), 2),
                ];
            })
            ->sortByDesc('unpaid_amount')
            ->values()
            ->all();
    }
}
