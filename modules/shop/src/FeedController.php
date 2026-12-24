<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FeedController extends Controller
{
    /**
     * Give a sales channel the file that the schedule made.
     */
    public function __invoke(Request $request, string $channel, string $secret, string $extension): BinaryFileResponse
    {
        $feed = isset(Channel::ALL[$channel]) ? Feed::query()->find($channel) : null;
        abort_if($feed === null || ! hash_equals($feed->secret, $secret) || $feed->map()::EXTENSION !== $extension, 404);
        $file = $feed->file() ?? abort(404);

        if ($request->isMethod('GET')) {
            $feed->update(['read_at' => now()]);
        }

        return response()->file($file, [
            'Content-Type' => $feed->map()::CONTENT_TYPE,
            'X-Robots-Tag' => 'noindex',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-cache',
        ])->setPrivate();
    }
}
