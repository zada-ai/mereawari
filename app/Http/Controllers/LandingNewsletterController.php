<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingSubscriber;
use Illuminate\Http\Request;

/** Newsletter signup from the landing page. */
class LandingNewsletterController extends BaseController
{
    public function subscribe(Request $request)
    {
        // Hidden field that only bots fill in: pretend it worked.
        if ($request->filled('website')) {
            return response()->json(['status' => 'ok']);
        }

        $request->merge(['email' => trim((string) $request->input('email'))]);

        $data = $request->validate(['email' => 'required|email:rfc|max:190']);

        $subscriber = LandingSubscriber::firstOrNew(['email' => strtolower(trim($data['email']))]);
        $subscriber->locale = $subscriber->locale ?: session('selectedLocale');
        $subscriber->unsubscribed_at = null;
        $subscriber->save();

        return response()->json(['status' => 'ok']);
    }
}
