<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

const TRACKING_FILE = __DIR__ . '/tracking.json';
const TRACKING_LOCK = __DIR__ . '/tracking.lock';

const STATUS_LABELS = [
    'recibido-managua' => 'Recibido en Managua',
    'despachado-matagalpa' => 'Despachado a Matagalpa',
    'recibido-matagalpa' => 'Recibido en Matagalpa',
    'entregado' => 'Entregado al cliente',
];

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function normalizeCode(string $code): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $code) ?? '');
}

function authorizationToken(): string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
        return trim($matches[1]);
    }

    return '';
}

function readTracking(): array
{
    if (!is_file(TRACKING_FILE)) {
        return ['shipments' => []];
    }

    $data = json_decode((string) file_get_contents(TRACKING_FILE), true);
    if (!is_array($data) || !isset($data['shipments']) || !is_array($data['shipments'])) {
        return ['shipments' => []];
    }

    return $data;
}

function writeTracking(array $data): void
{
    $json = json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    if ($json === false || file_put_contents(TRACKING_FILE, $json . PHP_EOL, LOCK_EX) === false) {
        respond(500, ['error' => 'No se pudo guardar el seguimiento.']);
    }
}

function queryCargoTrack(string $code): array
{
    $curl = curl_init('https://gc.cargotrack.net/m/track.asp');
    if ($curl === false) {
        return ['ok' => false];
    }

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'action2' => 'process',
            'track' => $code,
        ]),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CAINFO => __DIR__ . '/cacert.pem',
    ]);

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($response === false || $httpCode !== 200 || $error !== '') {
        return ['ok' => false];
    }

    return [
        'ok' => true,
        'arrived' => stripos($response, 'IN DESTINATION COUNTRY') !== false,
    ];
}

function updateShipment(array $input): array
{
    $code = normalizeCode((string) ($input['code'] ?? ''));
    $status = (string) ($input['status'] ?? '');
    $location = trim((string) ($input['location'] ?? ''));
    $note = trim((string) ($input['note'] ?? ''));

    if (!preg_match('/^[A-Z0-9-]{3,50}$/', $code)) {
        respond(422, ['error' => 'Código de seguimiento inválido.']);
    }

    if (!array_key_exists($status, STATUS_LABELS)) {
        respond(422, ['error' => 'Estado de seguimiento inválido.']);
    }

    if ($location === '' || $note === '') {
        respond(422, ['error' => 'La ubicación y la nota son obligatorias.']);
    }

    $lock = fopen(TRACKING_LOCK, 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        respond(500, ['error' => 'No se pudo iniciar la actualización.']);
    }

    try {
        $data = readTracking();
        $existing = $data['shipments'][$code] ?? null;
        $statusOrder = array_keys(STATUS_LABELS);
        $newIndex = array_search($status, $statusOrder, true);

        $timestamp = gmdate('c');
        $history = is_array($existing['history'] ?? null) ? $existing['history'] : [];

        if (is_array($existing)) {
            $currentIndex = array_search(
                (string) ($existing['currentStatus'] ?? ''),
                $statusOrder,
                true
            );

            if ($currentIndex !== false && $newIndex < $currentIndex) {
                $history = array_values(array_filter(
                    $history,
                    static function (array $entry) use ($statusOrder, $newIndex): bool {
                        $entryIndex = array_search(
                            (string) ($entry['status'] ?? ''),
                            $statusOrder,
                            true
                        );

                        return $entryIndex !== false && $entryIndex <= $newIndex;
                    }
                ));
            }
        }

        $history[] = [
            'status' => $status,
            'location' => $location,
            'note' => $note,
            'timestamp' => $timestamp,
        ];

        $data['shipments'][$code] = [
            'code' => $code,
            'currentStatus' => $status,
            'history' => $history,
            'updatedAt' => $timestamp,
        ];

        writeTracking($data);
        return $data['shipments'][$code];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $code = normalizeCode((string) ($_GET['code'] ?? ''));
    if (!preg_match('/^[A-Z0-9-]{3,50}$/', $code)) {
        respond(422, ['error' => 'Código de seguimiento inválido.']);
    }

    $data = readTracking();
    $shipment = $data['shipments'][$code] ?? null;
    if (is_array($shipment)) {
        respond(200, ['shipment' => $shipment]);
    }

    $cargoResult = queryCargoTrack($code);
    if (!$cargoResult['ok']) {
        respond(502, ['error' => 'No se pudo consultar CargoTrack.']);
    }

    if (!$cargoResult['arrived']) {
        respond(404, ['error' => 'El paquete aún no ha llegado al país de destino.']);
    }

    $shipment = updateShipment([
        'code' => $code,
        'status' => 'recibido-managua',
        'location' => 'Managua',
        'note' => 'Llegó al país de destino. Seguimiento nacional iniciado.',
    ]);

    respond(200, [
        'shipment' => $shipment,
        'destinationArrived' => true,
    ]);
}

if ($method === 'POST') {
    $configuredPassword = getenv('ADMIN_PASSWORD');
    if (!is_string($configuredPassword) || $configuredPassword === '') {
        respond(503, ['error' => 'El acceso administrativo no está configurado.']);
    }

    if (!hash_equals($configuredPassword, authorizationToken())) {
        respond(401, ['error' => 'Credenciales administrativas inválidas.']);
    }

    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        respond(400, ['error' => 'La solicitud debe contener JSON válido.']);
    }

    if (($input['action'] ?? '') === 'login') {
        respond(200, ['authenticated' => true]);
    }

    respond(200, ['shipment' => updateShipment($input)]);
}

respond(405, ['error' => 'Método no permitido.']);
