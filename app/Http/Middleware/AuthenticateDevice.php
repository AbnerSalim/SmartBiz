<?php
namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Device token is required.',
            ], 401);
        }

        $device = Device::where(
            'token_hash',
            hash('sha256', $token)
        )->first();

        if (!$device) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid device token.',
            ], 401);
        }

        $request->attributes->set('device', $device);

        return $next($request);
    }
}