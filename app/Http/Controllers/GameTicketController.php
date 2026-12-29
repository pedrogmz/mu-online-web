<?php

namespace App\Http\Controllers;

use App\Auth\GameAccount;
use App\Game\OpenMu\OpenMuApiUnavailable;
use App\Game\OpenMu\OpenMuLoginTicketApi;
use App\Game\Versions\Contracts\GameVersionProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Hands the signed-in player's game client a ticket that replaces the in-game login form.
 */
final class GameTicketController extends Controller
{
    /**
     * Issues one ticket for the account of the current website session, never for a name in the request.
     */
    public function __invoke(
        Request $request,
        GameVersionProfile $versionProfile,
        OpenMuLoginTicketApi $loginTicketApi,
    ): JsonResponse {
        abort_unless($versionProfile->capabilities()->accountsThroughApi, 404);

        $account = $request->user();
        abort_unless($account instanceof GameAccount, 401);

        try {
            $ticket = $loginTicketApi->issue($account->username);
        } catch (OpenMuApiUnavailable) {
            abort(503);
        }

        abort_if($ticket === null, 429);

        return response()
            ->json(['token' => $ticket->token, 'expiresAt' => $ticket->expiresAt], 201)
            ->header('Cache-Control', 'no-store, private');
    }
}
