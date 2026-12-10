<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\PublicApi\HotelPublicApiKeyService;
use App\Services\PublicApi\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifies the hotel of a public API request from the `X-Hotel-Api-Key` header and applies its CORS rules.
 *
 * The hotel only ever comes from a verified key: it is stored as the `hotel` request attribute and in
 * `TenantContext`, so `BelongsToHotel` models are filtered by it. A `hotel_id` in the body or query is ignored.
 * A missing or unknown key, a disabled integration and an inactive hotel all get the same generic 401.
 */
class ResolveHotelFromPublicApiKey
{
    private const ALLOWED_METHODS = 'GET, POST, OPTIONS';

    private const ALLOWED_HEADERS = 'Content-Type, X-Hotel-Api-Key, Accept';

    public function __construct(
        private HotelPublicApiKeyService $keys,
        private TenantContext $tenant,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // A browser preflight never carries the key, so it cannot be tied to a hotel. It only asks what is
        // allowed; the real request is still checked against the hotel's origins below.
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight();
        }

        $hotel = $this->keys->findHotel((string) $request->header('X-Hotel-Api-Key', ''));

        if ($hotel === null) {
            return response()->json(['message' => __('public-api.invalid_credentials')], 401);
        }

        $origin = $request->headers->get('Origin');
        $allowedOrigins = $this->normalizedOrigins($hotel->allowed_web_origins ?? []);

        if ($origin !== null && $allowedOrigins !== [] && ! in_array($this->normalizeOrigin($origin), $allowedOrigins, true)) {
            return response()->json(['message' => __('public-api.origin_not_allowed')], 403);
        }

        $request->attributes->set('hotel', $hotel);
        $this->tenant->set($hotel->id);

        try {
            $response = $next($request);
        } finally {
            $this->tenant->clear();
        }

        return $this->withCorsHeaders($response, $origin, $allowedOrigins);
    }

    private function preflight(): Response
    {
        return response()->noContent()->withHeaders([
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => self::ALLOWED_METHODS,
            'Access-Control-Allow-Headers' => self::ALLOWED_HEADERS,
            'Access-Control-Max-Age' => '600',
        ]);
    }

    /**
     * @param  list<string>  $allowedOrigins
     */
    private function withCorsHeaders(Response $response, ?string $origin, array $allowedOrigins): Response
    {
        if ($origin === null) {
            return $response;
        }

        // Without a list of origins any website may call the API (the key is still required).
        $response->headers->set('Access-Control-Allow-Origin', $allowedOrigins === [] ? '*' : $origin);
        $response->headers->set('Access-Control-Allow-Methods', self::ALLOWED_METHODS);
        $response->headers->set('Access-Control-Allow-Headers', self::ALLOWED_HEADERS);
        $response->headers->set('Vary', 'Origin');

        return $response;
    }

    /**
     * @param  array<int, mixed>  $origins
     * @return list<string>
     */
    private function normalizedOrigins(array $origins): array
    {
        return array_values(array_unique(array_map(
            fn (mixed $origin): string => $this->normalizeOrigin((string) $origin),
            $origins,
        )));
    }

    private function normalizeOrigin(string $origin): string
    {
        return strtolower(rtrim(trim($origin), '/'));
    }
}
