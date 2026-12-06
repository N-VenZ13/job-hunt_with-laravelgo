<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Http\Responses\FailedPasswordResetLinkRequestResponse;

/**
 * Fortify answers "we can't find a user with that email address" for an
 * unknown email, which lets anyone check who has an account. For an unknown
 * email, or one that asked for a link a moment ago, we answer exactly like a
 * successful request instead. Other failures keep Fortify's behaviour.
 */
class PasswordResetLinkFailedResponse extends FailedPasswordResetLinkRequestResponse
{
    public function toResponse($request)
    {
        if (in_array($this->status, [Password::INVALID_USER, Password::RESET_THROTTLED], true)) {
            return back()->with('status', trans(Password::RESET_LINK_SENT));
        }

        return parent::toResponse($request);
    }
}
