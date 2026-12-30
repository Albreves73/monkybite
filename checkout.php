<?php

session_start();

$config = include __DIR__ . "/config.php";

// =======================================
// RECEBER DADOS DO CADASTRO VIA POST
// =======================================

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die("Invalid checkout request. Please start again.");
}

$plan = $_POST["plan"] ?? "";
$email = trim($_POST["email"] ?? "");
$firstName = trim($_POST["first_name"] ?? "");
$lastName = trim($_POST["last_name"] ?? "");
$password = $_POST["password"] ?? "";
$confirmPassword = $_POST["confirm_password"] ?? "";

$name = trim($firstName . " " . $lastName);

// =======================================
// VALIDAR DADOS
// =======================================

$allowedPlans = ["free", "starter", "pro", "enterprise"];

if (!in_array($plan, $allowedPlans, true)) {
    die("Invalid subscription plan.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die("Invalid email address.");
}

if ($firstName === "" || $lastName === "") {
    die("Please enter your full name.");
}

if ($password === "" || $password !== $confirmPassword) {
    die("Passwords do not match.");
}

// =======================================
// PREPARAR DADOS DO USUÁRIO
// =======================================

session_regenerate_id(true);

$checkoutUser = [
    "name" => $name,
    "email" => $email,
    "password" => $password,
    "plan" => $plan
];

// =======================================
// PLANO FREE - SEM PAGAMENTO
// =======================================

if ($plan === "free") {

    $_SESSION["pending_user"] = $checkoutUser;

    unset($_SESSION["checkout_user"]);

    header("Location: payment-success.php");
    exit;
}

// =======================================
// PLANOS PAGOS - SQUARE
// =======================================

$_SESSION["checkout_user"] = $checkoutUser;

// =======================================
// DADOS DO SQUARE
// =======================================

$applicationId = $config["square_application_id"];
$locationId = $config["square_location_id"];

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Checkout — MonkyBite</title>

<link rel="stylesheet" href="style.css">

<script src="https://web.squarecdn.com/v1/square.js"></script>

<style>

.checkout-container {
    background: white;
    padding: 40px;
    border-radius: 8px;
    box-shadow: 0 0 10px rgba(0,0,0,0.1);
    width: 100%;
    max-width: 480px;
    margin: 60px auto;
}

.checkout-container h2 {
    margin-bottom: 10px;
    text-align: center;
    color: #1a2a4f;
}

.checkout-container p {
    text-align: center;
    margin-bottom: 20px;
}

#card-container {
    margin-bottom: 15px;
}

#payButton {
    width: 100%;
    padding: 14px;
    margin-top: 15px;
    background-color: #1a73e8;
    color: white;
    border: none;
    border-radius: 6px;
    font-size: 16px;
    cursor: pointer;
}

#payButton:hover {
    background-color: #0049c6;
}

#payButton:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

#error {
    color: red;
    text-align: center;
    margin-top: 10px;
}

.wallet-buttons {
    margin-bottom: 20px;
}

.wallet-buttons > div {
    margin-bottom: 10px;
}

#apple-pay-button {
    -webkit-appearance: -apple-pay-button;
    -apple-pay-button-type: buy;
    -apple-pay-button-style: black;
    width: 100%;
    height: 48px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    display: none;
}

.divider {
    text-align: center;
    margin: 20px 0;
    color: #777;
    font-size: 14px;
}

</style>

</head>

<body>

<header>

    <a href="index.html" class="logo">
        <img src="logo.png" alt="MonkyBite Logo">
        <span class="brand-name">MonkyBite</span>
    </a>

    <div class="nav-wrapper">

        <nav class="nav-desktop">
            <a href="index.html">HOME</a>
            <a href="login.html">LOGIN</a>
            <a href="plans.html">SIGN UP</a>
            <a href="contact.html">CONTACT</a>
        </nav>

        <button class="hamburger" id="hamburger-btn">☰</button>

        <nav class="nav-mobile hidden" id="mobile-nav">
            <a href="index.html">HOME</a>
            <a href="login.html">LOGIN</a>
            <a href="plans.html">SIGN UP</a>
            <a href="contact.html">CONTACT</a>
        </nav>

    </div>

</header>

<div class="go-back-wrapper">
    <a href="javascript:history.back()" class="go-back">Go Back</a>
</div>

<div class="checkout-container">

    <h2>Complete Your Payment</h2>

    <p>
        Selected plan:
        <?php echo strtoupper(htmlspecialchars($plan)); ?>
    </p>

    <div class="wallet-buttons">

        <div id="google-pay-button"></div>

        <button
            id="apple-pay-button"
            type="button">
        </button>

    </div>

    <div class="divider">
        OR PAY WITH CREDIT / DEBIT CARD
    </div>

    <div id="card-container"></div>

    <button id="payButton" type="button">
        Pay Now
    </button>

    <div id="error"></div>

</div>

<footer>
    <p>© 2025 MonkyBite</p>
</footer>

<script>

// =======================================
// CONFIGURAÇÕES
// =======================================

const plan = <?php echo json_encode($plan); ?>;

const applicationId = <?php echo json_encode($applicationId); ?>;

const locationId = <?php echo json_encode($locationId); ?>;

const errorBox = document.getElementById("error");

const payButton = document.getElementById("payButton");

// =======================================
// VALORES DOS PLANOS
// =======================================

const planPrices = {
    starter: "4.99",
    pro: "9.99",
    enterprise: "19.99"
};

const amount = planPrices[plan];

// =======================================
// ENVIAR PAGAMENTO AO SERVIDOR
// =======================================

async function sendPayment(token, method) {

    errorBox.innerText = "";

    payButton.disabled = true;

    try {

        const res = await fetch("process-payment.php", {

            method: "POST",

            headers: {
                "Content-Type": "application/json"
            },

            body: JSON.stringify({
                token: token,
                plan: plan,
                method: method
            })

        });

        const result = await res.json();

        if (result.success) {

            window.location.href = "payment-success.php";

        } else {

            errorBox.innerText =
                result.error || "Payment failed.";

            payButton.disabled = false;

        }

    } catch (error) {

        console.error(error);

        errorBox.innerText =
            "Unable to process payment. Please try again.";

        payButton.disabled = false;

    }

}

// =======================================
// INICIAR SQUARE
// =======================================

async function startSquare() {

    try {

        if (!amount) {
            throw new Error("Invalid subscription plan.");
        }

        const payments = Square.payments(
            applicationId,
            locationId
        );

        const paymentRequest = payments.paymentRequest({

            countryCode: "US",

            currencyCode: "USD",

            total: {
                amount: amount,
                label: "MonkyBite Cloud Storage"
            }

        });

        // ===================================
        // CREDIT / DEBIT CARD
        // ===================================

        const card = await payments.card();

        await card.attach("#card-container");

        payButton.onclick = async function() {

            try {

                errorBox.innerText = "";

                payButton.disabled = true;

                const result = await card.tokenize();

                if (result.status === "OK") {

                    await sendPayment(
                        result.token,
                        "card"
                    );

                } else {

                    throw new Error(
                        "Card verification failed."
                    );

                }

            } catch (error) {

                console.error(error);

                errorBox.innerText =
                    error.message || "Card payment failed.";

                payButton.disabled = false;

            }

        };

        // ===================================
        // APPLE PAY
        // ===================================

        try {

            const applePay = await payments.applePay(
                paymentRequest
            );

            const appleButton =
                document.getElementById("apple-pay-button");

            appleButton.style.display = "block";

            appleButton.onclick = async function() {

                try {

                    const result = await applePay.tokenize();

                    if (result.status === "OK") {

                        await sendPayment(
                            result.token,
                            "apple_pay"
                        );

                    } else {

                        throw new Error(
                            "Apple Pay payment failed."
                        );

                    }

                } catch (error) {

                    console.error(error);

                    errorBox.innerText =
                        error.message || "Apple Pay failed.";

                }

            };

        } catch (error) {

            console.log("Apple Pay unavailable:", error);

            document.getElementById(
                "apple-pay-button"
            ).style.display = "none";

        }

        // ===================================
        // GOOGLE PAY
        // ===================================

        try {

            const googlePay = await payments.googlePay(
                paymentRequest
            );

            await googlePay.attach(
                "#google-pay-button"
            );

        } catch (error) {

            console.log("Google Pay unavailable:", error);

            document.getElementById(
                "google-pay-button"
            ).style.display = "none";

        }

    } catch (error) {

        console.error("SQUARE ERROR:", error);

        errorBox.innerText =
            "Unable to initialize payment. Please try again.";

    }

}

// =======================================
// INICIAR
// =======================================

startSquare();


// =======================================
// MENU MOBILE
// =======================================

const hamburger =
    document.getElementById("hamburger-btn");

const mobileNav =
    document.getElementById("mobile-nav");

if (hamburger && mobileNav) {

    hamburger.addEventListener("click", function() {

        mobileNav.classList.toggle("hidden");

    });

}

</script>

</body>
</html>
