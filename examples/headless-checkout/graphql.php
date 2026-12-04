<?php
/**
 * Same-origin GraphQL proxy for the headless checkout example.
 *
 * Magento GraphQL sends no CORS headers, so the page (its own origin, like a real headless storefront)
 * calls this file, which forwards the request to Magento server-side - the backend-for-frontend pattern
 * Next.js / Remix storefronts use. Development only.
 */
declare(strict_types=1);

$upstream = getenv('MAGENTO_GRAPHQL_URL') ?: 'https://magento-demo.test/graphql';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

$headers = ['Content-Type: application/json', 'Accept: application/json'];
foreach (['HTTP_AUTHORIZATION' => 'Authorization', 'HTTP_STORE' => 'Store'] as $server => $name) {
    if (!empty($_SERVER[$server])) {
        $headers[] = $name . ': ' . $_SERVER[$server];
    }
}

$curl = curl_init($upstream);
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => file_get_contents('php://input'),
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 60,
    // Herd's *.test certificates come from a local CA that PHP's curl does not trust.
    CURLOPT_SSL_VERIFYPEER => !str_ends_with((string) parse_url($upstream, PHP_URL_HOST), '.test'),
]);
$body = curl_exec($curl);
$status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
$error = curl_error($curl);

header('Content-Type: application/json');
header('Cache-Control: no-store');
if ($body === false) {
    http_response_code(502);
    echo json_encode(['errors' => [['message' => 'Could not reach Magento: ' . $error]]]);
    exit;
}
http_response_code($status ?: 502);
echo $body;
