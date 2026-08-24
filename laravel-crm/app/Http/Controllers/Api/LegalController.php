<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agreement;
use App\Models\Booking;
use App\Models\DocumentChecklistItem;
use App\Services\AgreementService;
use Illuminate\Http\Request;

class LegalController extends Controller
{
    public function __construct(private AgreementService $agreements) {}

    /** Legal work queue: confirmed/verified bookings awaiting document dispatch/registration. */
    public function bookings(Request $request)
    {
        $q = Booking::with('lead:id,name,email,phone')
            ->whereIn('status', ['confirmed', 'verified'])
            ->latest();
        return response()->json($q->paginate((int) $request->query('per_page', 50)));
    }

    public function index(Booking $booking)
    {
        return response()->json([
            'booking' => $booking->load(['lead:id,name,email,phone', 'project:id,name', 'plot:id,number']),
            'agreements' => Agreement::where('booking_id', $booking->id)->latest()->get(),
            'documents' => DocumentChecklistItem::where('booking_id', $booking->id)->get(),
        ]);
    }

    /** Dispatch the legal document pack (AFS + allotment + schedule) to the customer (14b). */
    public function dispatch(Booking $booking)
    {
        return response()->json($this->agreements->dispatchLegalPack($booking));
    }
}
