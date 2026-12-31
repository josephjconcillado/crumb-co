# Map setup

Three separate services. Each can be changed in `.env`.

| Job | Default | Key |
|---|---|---|
| Map picture | OpenFreeMap | None |
| Address to point | OpenStreetMap Nominatim | None. Set `GEOCODER_EMAIL` |
| Road route | Straight-line estimate | Set one up below |

## Real road routes

Until you do this, the map shows a dashed line and arrival times are rough. OpenRouteService has a free plan:

1. Create an account at openrouteservice.org and make a token.
2. In `.env`: `ROUTING_DRIVER=ors` and `ORS_API_KEY=...`
3. `php artisan config:cache`

With your own OSRM server: `ROUTING_DRIVER=osrm` and `ROUTING_URL=https://your-server`. The public OSRM demo server is not meant for businesses.

Each order asks for one route and keeps it. If the service fails, the estimate is used and the order still goes through.

## Addresses

Nominatim allows light use: no more than one request a second, with contact details. Answers are cached for 60 days. For heavier use, point `GEOCODER_URL` at a paid service with the same response format. Lookups are limited to Canada in `Geo::geocode()`. When an address is not found, the customer places a pin.

## Another map style

Set `MAP_STYLE_URL` to any MapLibre style address. The security policy allows that host automatically. If tiles or fonts come from a different host, add it in `app/Http/Middleware/SecurityHeaders.php`.
