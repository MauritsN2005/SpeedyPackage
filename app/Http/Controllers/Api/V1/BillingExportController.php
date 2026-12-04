<?php

/*
 * Hier komen de API-verzoeken van het facturatiesysteem binnen.
 */

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BillingClient;
use App\Services\Facturatie\BillingExports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\PersonalAccessToken;

class BillingExportController extends Controller
{
    /**
     * Ik controleer de aanvraagsleutel en geef terug of de export nieuw is of al bestond.
     */
    public function store(Request $request, BillingExports $exports): JsonResponse
    {
        $client = $this->client($request);
        $input = Validator::make(['idempotency_key' => $request->header('Idempotency-Key')], [
            'idempotency_key' => ['required', 'string', 'regex:/^[a-zA-Z0-9._:-]{1,128}$/D'],
        ])->validate();

        $result = $exports->create($client, $input['idempotency_key']);

        return response()->json(['data' => $result['export']], $result['new'] ? 201 : 200);
    }

    /**
     * Het factuurnummer gaat mee bij het bevestigen van een eerder opgehaalde export.
     */
    public function confirm(Request $request, int $export, BillingExports $exports): JsonResponse
    {
        $client = $this->client($request);
        $input = $request->validate(['factuurnummer' => ['required', 'string', 'max:120']]);

        return response()->json(['data' => $exports->acknowledge($client, $export, $input['factuurnummer'])]);
    }

    /**
     * Voor deze API is een actief facturatieaccount met het juiste token nodig.
     */
    private function client(Request $request): BillingClient
    {
        $client = $request->user();
        abort_unless($client instanceof BillingClient && $client->is_active &&
            $client->currentAccessToken() instanceof PersonalAccessToken && $client->tokenCan('billing:export'), 403);

        return $client;
    }
}
