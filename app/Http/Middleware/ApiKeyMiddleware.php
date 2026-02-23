<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-Microservice-Key');
        $allowedKey = config('app.microservice_api_key');
        
        // Validar API Key
        if (!$apiKey || $apiKey !== $allowedKey) {
            return response()->json([
                'error' => true,
                'message' => 'Unauthorized: Invalid API Key'
            ], 401);
        }
        
        // Validar IP (si está configurado)
        $allowedIps = config('app.microservice_allowed_ips');
        if (!empty($allowedIps)) {
            $clientIp = $request->ip();
            $ipsArray = explode(',', $allowedIps);
            $ipsArray = array_map('trim', $ipsArray);
            
            if (!in_array($clientIp, $ipsArray) && !in_array('*', $ipsArray)) {
                return response()->json([
                    'error' => true,
                    'message' => 'Forbidden: IP not allowed'
                ], 403);
            }
        }
        
        return $next($request);
    }
}