<?php

ini_set('display_errors', 0);
error_reporting(E_ALL);

session_start();

header('Content-Type: application/json');

$config = include __DIR__ . "/config.php";

// =======================================
// DADOS DO CHECKOUT — SESSÃO DO SERVIDOR
// =======================================

$user = $_SESSION["checkout_user"] ?? null;

if (!$user || !is_array($user)) {
    echo json_encode([
        "success" => false,
        "error" => "Your checkout session expired. Please start again."
    ]);
    exit;
}

// =======================================
// DADOS RECEBIDOS DO PAGAMENTO
// =======================================

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    echo json_encode([
        "success" => false,
        "error" => "Invalid payment request."
    ]);
    exit;
}

$token  = $data["token"] ?? null;
$plan   = $data["plan"] ?? null;
$method = $data["method"] ?? "card";

if (!$token || !$plan) {
    echo json_encode([
        "success" => false,
        "error" => "Missing payment information."
    ]);
    exit;
}

// =======================================
// VALIDAR PLANO
// =======================================

$amounts = [
    "starter"    => 499,
    "pro"        => 999,
    "enterprise" => 1999
];

if (!isset($amounts[$plan]) || $plan !== ($user["plan"] ?? null)) {
    echo json_encode([
        "success" => false,
        "error" => "Invalid checkout plan."
    ]);
    exit;
}

$amount = $amounts[$plan];

// =======================================
// PAYPAL
// =======================================

if ($method === "paypal") {
    echo json_encode([
        "success" => false,
        "error" => "PayPal payments are temporarily unavailable. Please use another payment method."
    ]);
    exit;
}

// =======================================
// VALIDAR MÉTODO SQUARE
// =======================================

$allowedMethods = ["card", "apple_pay", "google_pay"];

if (!in_array($method, $allowedMethods, true)) {
    echo json_encode([
        "success" => false,
        "error" => "Invalid payment method."
    ]);
    exit;
}

if (
    empty($config["square_access_token"]) ||
    empty($config["square_location_id"])
) {
    echo json_encode([
        "success" => false,
        "error" => "Payment configuration error."
    ]);
    exit;
}

// =======================================
// PAGAMENTO VIA SQUARE
// =======================================

$payload = [
    "idempotency_key" => bin2hex(random_bytes(16)),
    "amount_money" => [
        "amount" => $amount,
        "currency" => "USD"
    ],
    "source_id" => $token,
    "location_id" => $config["square_location_id"],
    "note" => "MonkyBite subscription for " .
        $user["email"] . " (" . $plan . ")"
];

$ch = curl_init("https://connect.squareup.com/v2/payments");

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        "Authorization: Bearer " . $config["square_access_token"],
        "Square-Version: 2025-10-16"
    ]
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);

curl_close($ch);

if ($response === false || $curlError) {
    error_log("Square connection error: " . $curlError);

    echo json_encode([
        "success" => false,
        "error" => "Unable to connect to the payment service. Please try again."
    ]);
    exit;
}

$result = json_decode($response, true);

// =======================================
// CONFIRMAR PAGAMENTO SQUARE
// =======================================

if (
    $httpCode >= 200 &&
    $httpCode < 300 &&
    isset($result["payment"]["status"]) &&
    $result["payment"]["status"] === "COMPLETED"
) {

    $_SESSION["pending_user"] = [
        "name" => $user["name"],
        "email" => $user["email"],
        "password" => $user["password"],
        "plan" => $user["plan"]
    ];

    unset($_SESSION["checkout_user"]);

    echo json_encode([
        "success" => true
    ]);

    exit;
}

// =======================================
// ERRO NO PAGAMENTO
// =======================================

$errorMessage = $result["errors"][0]["detail"]
    ?? "Payment was not completed. Please try again.";

error_log("Square payment error: " . $errorMessage);

echo json_encode([
    "success" => false,
    "error" => $errorMessage
]);

exit;

?>
