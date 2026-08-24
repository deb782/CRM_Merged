<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class PaymentService
{
    public function __construct(
        private ActivityService $activity,
        private PostSalesService $postSales,
        private NotificationService $notify,
        private WhatsAppService $whatsapp,
    ) {}

    /** Record a payment against a booking and issue a serial receipt (N). */
    public function record(Booking $booking, array $data): Payment
    {
        $type = $data['type'] ?? 'token';
        $amount = (int) ($data['amount'] ?? ($type === 'token' ? $booking->token_amount : 0));

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'lead_id' => $booking->lead_id,
            'type' => $type,
            'amount' => $amount,
            'method' => $data['method'] ?? 'online',
            'reference' => $data['reference'] ?? null,
            'gateway' => $data['gateway'] ?? 'manual',
            'gateway_ref' => $data['gateway_ref'] ?? null,
            'status' => 'received',
            'received_at' => now(),
            'receipt_no' => $this->receiptNo(),
            'receipt_issued_at' => now(),
            'meta' => $data['meta'] ?? null,
        ]);

        // Token/EOI payment marks the booking token as paid
        if (in_array($type, ['token', 'eoi'])) {
            $booking->update([
                'token_status' => 'paid',
                'token_paid_at' => now(),
                'payment_ref' => $payment->gateway_ref ?: $payment->receipt_no,
            ]);
            $this->postSales->confirmBooking($booking->fresh());
        }

        if ($booking->lead) {
            $this->activity->log($booking->lead, 'system', 'Payment received · '.$payment->receipt_no,
                '₹'.\App\Support\Money::group($amount).' ('.$type.' · '.$payment->method.')');
            $this->whatsapp->sendAuto($booking->lead, "Hi {$booking->lead->name}, we've received your payment of ₹".\App\Support\Money::group($amount).". Receipt: {$payment->receipt_no}. Thank you!", 'payment_received_confirmation', [$booking->lead->name, \App\Support\Money::group($amount), $payment->receipt_no]);
            if ($booking->lead->email) {
                $subject = "Payment received — thank you";
                $body = "<p>Hi {$booking->lead->name},</p><p>We have received your payment of <strong>₹".\App\Support\Money::group($amount)."</strong>.</p><p><strong>Receipt Number:</strong> {$payment->receipt_no}</p><p>Thank you. Your payment record has been updated.</p><p>Regards,<br>Central Vista Farms Team</p>";
                app(\App\Services\EmailService::class)->send($booking->lead, $subject, $body);
            }
            $this->notify->notify($booking->lead->owner_id, 'payment',
                'Payment received · ₹'.\App\Support\Money::group($amount),
                $booking->lead->name.' · '.$payment->receipt_no, '#/collections');
        }
        $this->notify->notifyPermission('accounts.manage', 'payment',
            'New payment to verify · ₹'.\App\Support\Money::group($amount),
            ($booking->lead->name ?? 'Customer').' · '.$payment->receipt_no, '#/collections');
        return $payment->fresh();
    }

    /** Accounts verification of a received payment (N). */
    public function verify(Payment $payment): Payment
    {
        $payment->update([
            'status' => 'verified',
            'verified_at' => now(),
            'verified_by' => Auth::id(),
        ]);
        if ($payment->lead) {
            $this->activity->log($payment->lead, 'system', 'Payment verified by accounts · '.$payment->receipt_no);
        }

        // Accounts approval of a booking (token/EOI) payment kicks off the post-sale hand-off:
        // confirm the booking, generate the instalment schedule, and move the customer to CRM.
        $booking = $payment->booking;
        if ($booking && in_array($payment->type, ['token', 'eoi'])) {
            if (! $booking->verified_at) {
                $booking->forceFill(['verified_at' => now(), 'verified_by' => Auth::id()])->save();
            }
            $this->postSales->confirmBooking($booking->fresh());
            app(PaymentScheduleService::class)->generateSchedule($booking->fresh());
            $this->handoffToCrm($booking->fresh(['lead']));
        }

        return $payment->fresh();
    }

    /** Move an approved booking's customer from the BDM bucket to the CRM (post-sale) bucket. */
    private function handoffToCrm(Booking $booking): void
    {
        $lead = $booking->lead;
        if (! $lead) {
            return;
        }
        $crmId = User::whereHas('role', fn ($q) => $q->where('slug', 'crm_head'))
            ->where('is_active', true)->value('id');
        if (! $crmId || (int) $lead->owner_id === (int) $crmId) {
            return;
        }
        $lead->forceFill(['owner_id' => $crmId])->save();
        Task::create([
            'lead_id' => $lead->id,
            'assigned_to' => $crmId,
            'title' => 'Customer relationship onboarding: '.$lead->name,
            'type' => 'follow_up',
            'due_at' => now()->addDay(),
            'priority' => 'high',
            'meta' => ['booking_id' => $booking->id, 'handoff' => 'accounts_to_crm'],
        ]);
        $this->activity->log($lead, 'system', 'Handed to Customer Relationship Manager',
            'Booking payment approved by accounts · '.$booking->booking_ref);
        $this->notify->notify($crmId, 'handoff', 'New customer assigned · '.$lead->name,
            $booking->booking_ref.' · payment approved by accounts', '#/collections');
    }

    /** Reconcile a payment against bank statement: matched -> reconciled, else discrepancy (N). */
    public function reconcile(Payment $payment, string $result, ?string $note = null): Payment
    {
        $status = $result === 'matched' ? 'reconciled' : 'discrepancy';
        $payment->update([
            'status' => $status,
            'reconciled_at' => now(),
            'reconciled_by' => Auth::id(),
            'reconcile_note' => $note,
        ]);
        if ($payment->lead) {
            $this->activity->log($payment->lead, 'system', 'Payment '.$status.' · '.$payment->receipt_no, $note);
        }
        return $payment->fresh();
    }

    /** R — mark a payment failed/bounced (e.g. cheque bounce) and reverse milestone allocation. */
    public function markFailed(Payment $payment, ?string $reason = null): Payment
    {
        $payment->update(['status' => 'failed', 'failure_reason' => $reason]);
        if ($payment->booking) {
            app(PaymentScheduleService::class)->syncStatuses($payment->booking);
        }
        if ($payment->lead) {
            $this->activity->log($payment->lead, 'system', 'Payment failed/bounced · '.$payment->receipt_no, $reason);
        }
        return $payment->fresh();
    }

    public function receiptNo(): string
    {
        $year = now()->format('Y');
        $count = Payment::whereYear('created_at', $year)->count() + 1;
        return sprintf('RCPT-%s-%05d', $year, $count);
    }
}