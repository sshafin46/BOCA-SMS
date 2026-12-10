<?php

namespace Boca\Sms\Http\Controllers;

use Boca\Sms\Services\Messenger;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Called by other systems, not by people:
 *  - Twilio: incoming texts and delivery receipts (checked by VerifyTwilioSignature)
 *  - Any external system: prescription status changes (checked by VerifyPmpToken)
 * Inside the PMP itself, prefer calling Sms::prescriptionStatusChanged() directly.
 */
class WebhookController extends Controller
{
    public function __construct(private Messenger $messenger)
    {
    }

    public function inbound(Request $request)
    {
        $from = (string) $request->input('From', '');
        $this->messenger->handleInbound($from, (string) $request->input('Body', ''),
            str_starts_with($from, 'whatsapp:') ? 'whatsapp' : 'sms', (string) $request->input('MessageSid', ''));

        // Empty reply: auto-replies are sent by our own code so they appear in the thread.
        return response('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 200, ['Content-Type' => 'text/xml']);
    }

    public function status(Request $request)
    {
        $this->messenger->updateStatus((string) $request->input('MessageSid', ''), (string) $request->input('MessageStatus', ''),
            $request->filled('ErrorCode') ? (string) $request->input('ErrorCode') : null);

        return response()->noContent();
    }

    /**
     * POST /sms/api/rx-status   (header X-PMP-Token)
     * {"rx_number":"1451688","status":"ready","facility":"...",
     *  "patient":{"pmp_id":"10897","first_name":"Maria","last_name":"Gonzalez","phone":"3475550142","language":"es"}}
     */
    public function rxStatus(Request $request)
    {
        $rx = (string) $request->input('rx_number', '');
        $status = (string) $request->input('status', '');
        if ($rx === '' || $status === '') {
            return response()->json(['error' => 'send rx_number and status'], 400);
        }
        try {
            $p = $this->messenger->prescriptionStatusChanged($rx, $status, (array) $request->input('patient', []), $request->input('facility'));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'rx_number' => $p->rx_number, 'status' => $p->status]);
    }
}
