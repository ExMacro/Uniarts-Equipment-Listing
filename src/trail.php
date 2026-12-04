<?php
/**
 * Trail API helpers. API docs: https://api-doc.trail.fi
 */

/**
 * Fetch every page of a Trail list endpoint.
 * Returns all data rows, or null if any page fails, so an incomplete list is never shown.
 */
function trail_fetch_all(string $url, string $code, int $maxPages = 100): ?array
{
    $allData = [];
    $page = 1;

    do {
        $sep = str_contains($url, '?') ? '&' : '?';
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url . $sep . "page=$page&per_page=100",
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Basic ' . $code,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);

        $json     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($json === false || $httpCode !== 200) {
            error_log("Trail API error: HTTP $httpCode for $url (page $page)");
            return null;
        }

        $response = json_decode($json, true);
        if (!is_array($response)) {
            error_log("Trail API error: invalid JSON for $url (page $page)");
            return null;
        }

        $allData    = array_merge($allData, $response['data'] ?? []);
        $totalPages = $response['metadata']['total_pages'] ?? 1;
        $page++;
    } while ($page <= $totalPages && $page <= $maxPages);

    return $allData;
}

/**
 * Fetch reservations for the given model ids, 50 ids per request.
 * Returns null on error.
 */
function trail_fetch_reservations(string $reservationsUrl, string $code, array $modelIds): ?array
{
    $all = [];
    foreach (array_chunk(array_values(array_unique($modelIds)), 50) as $chunk) {
        $query = implode('&', array_map(fn($id) => 'search%5Bmodel_ids%5D%5B%5D=' . (int)$id, $chunk));
        $rows = trail_fetch_all($reservationsUrl . '?' . $query, $code);
        if ($rows === null) {
            return null;
        }
        foreach ($rows as $row) {
            $all[$row['id']] = $row;
        }
    }
    return array_values($all);
}

/**
 * Count how many units of each model are taken now and when the next one is returned.
 *
 * A unit is taken when
 *  - its item has the `reserved` status (picked up). The return date is the end of
 *    the reservation in its `current_location`, if that reservation is visible.
 *  - an active reservation asks for the model without naming a specific item.
 * Item lists inside reservations are ignored because they also keep returned items.
 *
 * Also finds the start of the next future reservation of each model.
 *
 * Returns [model_id => ['taken' => int, 'next_free' => ?int, 'next_reservation' => ?int]]
 * (times are unix time; a key can be missing).
 *
 * Known limit: counts are per model, not per location. If a model is kept in several
 * locations, each one subtracts the full taken count, so "available" is too low.
 */
function reserved_by_model(array $items, array $reservations, int $now): array
{
    $result = [];
    $addTaken = function (int $modelId, int $count, ?int $freeAt) use (&$result, $now) {
        $result[$modelId]['taken'] = ($result[$modelId]['taken'] ?? 0) + $count;
        $result[$modelId]['next_free'] ??= null;
        // A loan that is already late gives no useful "frees up" date
        if ($freeAt !== null && $freeAt >= $now) {
            $next = $result[$modelId]['next_free'];
            $result[$modelId]['next_free'] = $next === null ? $freeAt : min($next, $freeAt);
        }
    };

    $endById = [];
    foreach ($reservations as $reservation) {
        $end = strtotime($reservation['end'] ?? '');
        if ($end !== false) {
            $endById[$reservation['id']] = $end;
        }
    }

    // Picked-up items: the reservation they are out on tells when they come back
    foreach ($items as $item) {
        if (in_array('reserved', $item['statuses'] ?? [], true)) {
            $loan = $item['current_location'] ?? null;
            $loanEnd = ($loan['class_name'] ?? '') === 'Reservation' ? ($endById[$loan['id'] ?? 0] ?? null) : null;
            $addTaken($item['model']['id'] ?? 0, max(1, (int)($item['quantity'] ?? 1)), $loanEnd);
        }
    }

    // Active reservations for a model without a specific item
    foreach ($reservations as $reservation) {
        $start = strtotime($reservation['start'] ?? '');
        $end   = strtotime($reservation['end'] ?? '');
        if ($start === false || $end === false || $start > $now || $end < $now) {
            continue;
        }
        foreach ($reservation['models_without_items'] ?? [] as $model) {
            $addTaken($model['id'] ?? 0, max(1, (int)($model['quantity'] ?? 1)), $end);
        }
    }

    // Start of the next reservation that has not begun yet. The item list of a
    // future reservation is reliable, because nothing in it has been returned yet.
    $modelByItem = [];
    foreach ($items as $item) {
        $modelByItem[$item['id'] ?? 0] = $item['model']['id'] ?? 0;
    }
    foreach ($reservations as $reservation) {
        $start = strtotime($reservation['start'] ?? '');
        if ($start === false || $start <= $now) {
            continue;
        }
        $modelIds = array_map(fn($model) => $model['id'] ?? 0, $reservation['models_without_items'] ?? []);
        foreach ($reservation['items'] ?? [] as $item) {
            if (isset($modelByItem[$item['id'] ?? 0])) {
                $modelIds[] = $modelByItem[$item['id']];
            }
        }
        foreach (array_unique($modelIds) as $modelId) {
            $next = $result[$modelId]['next_reservation'] ?? null;
            $result[$modelId]['next_reservation'] = $next === null ? $start : min($next, $start);
        }
    }

    return $result;
}

/**
 * Group Trail items by location, and within a location merge items of the
 * same manufacturer + model into one entry with a summed quantity.
 * $reserved comes from reserved_by_model(). If it is null,
 * 'available' and 'next_free' stay null.
 *
 * Returns a list of locations sorted by name (items without a location last):
 *   [ ['name' => 'Main Stage', 'items' => [
 *        ['manufacturer' => 'AKG', 'model' => 'C414B-XLS', 'description' => '…', 'quantity' => 4,
 *         'available' => 3, 'next_free' => 1763841600|null,
 *         'next_reservation' => 1764000000|null, 'image' => '…'|null], …
 *   ]], … ]
 */
function group_equipment(array $items, string $noLocationName, ?array $reserved = null): array
{
    // One image per model, used for items that have no image of their own
    $imageByModel = [];
    foreach ($items as $item) {
        $key = model_key($item);
        if (empty($imageByModel[$key]) && !empty($item['images'][0]['url'])) {
            $imageByModel[$key] = $item['images'][0]['url'];
        }
    }

    $locations = [];
    foreach ($items as $item) {
        $loc    = $item['location']['location'] ?? null;
        $locKey = isset($loc['id']) ? (string)$loc['id'] : '';
        if (!isset($locations[$locKey])) {
            $locations[$locKey] = [
                'name'  => $locKey === '' ? $noLocationName : ($loc['name'] ?? $loc['code'] ?? $locKey),
                'items' => [],
            ];
        }

        $modelKey = model_key($item);
        $entry = &$locations[$locKey]['items'][$modelKey];
        if ($entry === null) {
            $entry = [
                'model_id'     => $item['model']['id'] ?? 0,
                'manufacturer' => trim($item['model']['manufacturer'] ?? ''),
                'model'        => trim($item['model']['name'] ?? ''),
                // The items endpoint gives the model's description as model_description
                'description'  => trim($item['model_description'] ?? $item['model']['description'] ?? ''),
                'quantity'     => 0,
                'available'    => null,
                'next_free'    => null,
                'next_reservation' => null,
                'image'        => $item['images'][0]['url'] ?? $imageByModel[$modelKey] ?? null,
            ];
        }
        $entry['quantity'] += max(1, (int)($item['quantity'] ?? 1));
        unset($entry);
    }

    foreach ($locations as &$location) {
        if ($reserved !== null) {
            foreach ($location['items'] as &$entry) {
                $info = $reserved[$entry['model_id']] ?? ['taken' => 0];
                $entry['available'] = max(0, $entry['quantity'] - ($info['taken'] ?? 0));
                $entry['next_free'] = $info['next_free'] ?? null;
                $entry['next_reservation'] = $info['next_reservation'] ?? null;
            }
            unset($entry);
        }
        $location['items'] = array_values($location['items']);
        usort($location['items'], fn($a, $b) =>
            strnatcasecmp($a['manufacturer'] . ' ' . $a['model'], $b['manufacturer'] . ' ' . $b['model']));
    }
    unset($location);

    // Sort by location name; the "no location" group goes last
    uksort($locations, function ($a, $b) use ($locations) {
        if ($a === '' || $b === '') {
            return ($a === '') <=> ($b === '');
        }
        return strnatcasecmp($locations[$a]['name'], $locations[$b]['name']);
    });

    return array_values($locations);
}

function model_key(array $item): string
{
    return mb_strtolower(trim($item['model']['manufacturer'] ?? '') . '|' . trim($item['model']['name'] ?? ''));
}
