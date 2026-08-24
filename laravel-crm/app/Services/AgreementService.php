<?php

namespace App\Services;

use App\Models\Agreement;
use App\Models\Booking;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AgreementService
{
    public function __construct(
        private ActivityService $activity,
        private EmailService $email,
        private WhatsAppService $whatsapp,
    ) {}

    /** O — generate a RERA-style Agreement for Sale (AFS). Idempotent per booking. */
    public function generateAfs(Booking $booking): Agreement
    {
        $existing = Agreement::where('booking_id', $booking->id)->where('type', 'afs')->first();
        if ($existing) {
            return $existing;
        }
        $booking->loadMissing(['lead', 'plot', 'project', 'costSheet']);
        $lead = $booking->lead;
        $serial = $this->serial();
        $total = $booking->costSheet?->total ?? $booking->deal_value;

        $body = "AGREEMENT FOR SALE (RERA)\n"
            ."Ref: {$serial}    Booking: {$booking->booking_ref}\n\n"
            ."This Agreement for Sale is made between the Promoter and the Allottee "
            .($lead ? $lead->name : '')." for the sale of "
            .($booking->plot ? "Unit {$booking->plot->number}" : 'the said unit')
            .($booking->project ? " in the project \"{$booking->project->name}\"" : '').".\n\n"
            ."1. Total Consideration: ₹".\App\Support\Money::group($total)."\n"
            ."2. Payment Plan: as per the agreed milestone schedule.\n"
            ."3. Possession & Construction: as per RERA-registered timelines.\n"
            ."4. Defect Liability, Common Areas, and Conveyance: as per the Real Estate (Regulation and Development) Act, 2016.\n\n"
            ."The Allottee is entitled to a 5-day review period before execution.\n";

        $agreement = Agreement::create([
            'booking_id' => $booking->id,
            'lead_id' => $booking->lead_id,
            'type' => 'afs',
            'serial_no' => $serial,
            'body' => $body,
            'status' => 'draft',
            'created_by' => Auth::id(),
        ]);
        if ($lead) {
            $this->activity->log($lead, 'system', 'Agreement for Sale drafted', $serial);
        }
        return $agreement->fresh();
    }

    /** O — send for (mock) e-signature; opens the 5-day legal review window. */
    public function sendForSign(Agreement $agreement): Agreement
    {
        $reviewDays = (int) config('integrations.payments.afs_review_days', 5);
        $driver = config('integrations.esign.driver', 'mock');
        $agreement->update([
            'status' => 'sent_for_sign',
            'esign_provider' => $driver,
            'esign_ref' => strtoupper($driver).'-'.Str::random(12),
            'sent_for_sign_at' => now(),
            'review_until' => now()->addDays($reviewDays),
        ]);
        $lead = $agreement->lead;
        if ($lead) {
            $this->whatsapp->sendAuto($lead, "Your Agreement for Sale {$agreement->serial_no} is ready for e-signature. You have a {$reviewDays}-day review period.", 'agreement_ready', [$lead->name, $agreement->serial_no, $reviewDays]);
            if ($lead->email) {
                $this->email->send(
    $lead,
    "Your Agreement for Sale is ready",
    "<p>Hi {$lead->name},</p>
    <p>Your Agreement for Sale <strong>{$agreement->serial_no}</strong> is ready for review and e-signature.</p>
    <p>You have a <strong>{$reviewDays}-day review period</strong>.</p>
    <p>Please review the agreement carefully and contact our team if you have any questions.</p>
    <p>Regards,<br>Central Vista Farms Team</p>"
);
            }
            $this->activity->log($lead, 'system', 'AFS sent for e-signature', $agreement->esign_ref);
        }
        return $agreement->fresh();
    }

    /** O — mark the (mock) e-signature complete. */
    public function markSigned(Agreement $agreement): Agreement
    {
        $agreement->update(['status' => 'signed', 'signed_at' => now()]);
        if ($agreement->lead) {
            $this->activity->log($agreement->lead, 'system', 'AFS e-signed', $agreement->serial_no);
        }
        return $agreement->fresh();
    }

    public function uploadSigned(Agreement $agreement, string $path): Agreement
    {
        $agreement->update(['signed_file_path' => $path, 'status' => 'signed', 'signed_at' => $agreement->signed_at ?: now()]);
        return $agreement->fresh();
    }

    /** O — track registration at the sub-registrar office. */
    public function register(Agreement $agreement, string $registrationNo): Agreement
    {
        $agreement->update([
            'status' => 'registered',
            'registration_no' => $registrationNo,
            'registered_at' => now(),
        ]);
        if ($agreement->lead) {
            $this->activity->log($agreement->lead, 'system', 'AFS registered', $registrationNo);
            $this->whatsapp->sendAuto($agreement->lead, "Farm update from Central Vista Farms: Agreement registration completed, another step in the 28 acres taking shape around you. Registration No: {$registrationNo}.", 'registration_or_legal_update', ['Agreement registration completed', $registrationNo]);
 	    if ($agreement->lead->email) {
    $this->email->send(
        $agreement->lead,
        "Registration update — Central Vista Farms",
        "<p>Hi {$agreement->lead->name},</p>
        <p>We have an important registration update for your Central Vista Farms property.</p>
        <p><strong>Agreement registration has been completed.</strong></p>
        <p><strong>Registration Number:</strong> {$registrationNo}</p>
        <p>This is another important step in completing the legal process for your property.</p>
        <p>Our team will continue to keep you informed as the process progresses.</p>
        <p>Regards,<br>Central Vista Farms Team</p>"
    );
}
        }
        return $agreement->fresh();
    }

    /** Legal document pack dispatch (14b) — drafts + sends the AFS and a document pack to the customer. */
    public function dispatchLegalPack(Booking $booking): array
    {
        $agreement = $this->generateAfs($booking);
        if ($agreement->status === 'draft') {
            $agreement = $this->sendForSign($agreement);
        }
        $booking->loadMissing(['lead', 'plot', 'project']);
        $lead = $booking->lead;
        $docs = [
            'Agreement for Sale ('.$agreement->serial_no.')',
            'Allotment Letter',
            'Payment Schedule',
            'RERA Disclosure & Annexures',
        ];
        if ($lead) {
            $list = implode(', ', $docs);
            $this->whatsapp->sendAuto($lead, "Dear {$lead->name}, our legal team has dispatched your Central Vista Farms property documents: {$list}. Please review and complete the e-signature within the review window.", 'legal_documents_dispatched', [$lead->name, $list]);
            if ($lead->email) {
                $items = implode('', array_map(fn ($d) => "<li>{$d}</li>", $docs));
                $this->email->send(
                    $lead,
                    'Your Central Vista Farms legal documents',
                    "<p>Hi {$lead->name},</p>
                    <p>Our legal team has dispatched the following documents for your booking <strong>{$booking->booking_ref}</strong>:</p>
                    <ul>{$items}</ul>
                    <p>Please review each document carefully and complete the e-signature within the review window.</p>
                    <p>Regards,<br>Central Vista Farms — Legal Team</p>"
                );
            }
            $this->activity->log($lead, 'system', 'Legal documents dispatched to customer', implode(' · ', $docs));
        }
        app(\App\Services\NotificationService::class)->notifyPermission('crm.manage', 'legal',
            'Legal documents dispatched · '.($lead->name ?? 'Customer'), $booking->booking_ref, '#/legal');

        return [
            'agreement' => $agreement->fresh(),
            'documents' => $docs,
            'dispatched_at' => now(),
        ];
    }

    private function serial(): string
    {
        $year = now()->format('Y');
        $count = Agreement::where('type', 'afs')->whereYear('created_at', $year)->count() + 1;
        return sprintf('AFS-%s-%04d', $year, $count);
    }
}
