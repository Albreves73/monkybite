<?php
session_start();

if (!isset($_SESSION["pending_user"])) {
    die("No user data found. Please contact support.");
}

$user = $_SESSION["pending_user"];

$name     = trim($user["name"] ?? "");
$email    = trim($user["email"] ?? "");
$password = $user["password"] ?? "";
$plan     = $user["plan"] ?? "";

$config = include __DIR__ . "/config.php";

$NEXTCLOUD_BASE_URL = rtrim($config["nextcloud_host"], "/");
$ADMIN_USER = $config["admin_user"];
$ADMIN_PASS = $config["admin_pass"];

$success = false;
$errorMessage = "";

function ocsRequest($url, $method, $adminUser, $adminPass, $fields = []) {

    $ch = curl_init($url);

    $options = [
        CURLOPT_USERPWD        => $adminUser . ":" . $adminPass,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            "OCS-APIRequest: true",
            "Accept: application/json",
            "Content-Type: application/x-www-form-urlencoded"
        ],
        CURLOPT_TIMEOUT        => 30
    ];

    if ($method === "POST") {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($fields);
    }

    curl_setopt_array($ch, $options);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    curl_close($ch);

    if ($response === false || $curlError) {
        return [
            "success" => false,
            "statusCode" => 0,
            "message" => "Connection error with Nextcloud.",
            "data" => []
        ];
    }

    $data = json_decode($response, true);

    if (
        $httpCode < 200 ||
        $httpCode >= 300 ||
        !isset($data["ocs"]["meta"]["statuscode"])
    ) {
        return [
            "success" => false,
            "statusCode" => 0,
            "message" => "Invalid response from Nextcloud.",
            "data" => []
        ];
    }

    $statusCode = (int)$data["ocs"]["meta"]["statuscode"];

    return [
        "success" => $statusCode === 100,
        "statusCode" => $statusCode,
        "message" => $data["ocs"]["meta"]["message"] ?? "OK",
        "data" => $data["ocs"]["data"] ?? []
    ];
}

function setNextcloudQuota($email, $quota) {

    $phpBinary = "/usr/bin/php8.3";
    $occFile = "/var/www/monkybite-cloud/occ";

    $command = [
        $phpBinary,
        $occFile,
        "user:setting",
        $email,
        "files",
        "quota",
        $quota
    ];

    $escapedCommand = implode(
        " ",
        array_map("escapeshellarg", $command)
    );

    exec($escapedCommand . " 2>&1", $output, $returnCode);

    if ($returnCode !== 0) {
        return [
            "success" => false,
            "message" => "Could not apply storage quota."
        ];
    }

    $checkCommand = [
        $phpBinary,
        $occFile,
        "user:setting",
        $email,
        "files",
        "quota"
    ];

    $escapedCheck = implode(
        " ",
        array_map("escapeshellarg", $checkCommand)
    );

    exec($escapedCheck . " 2>&1", $checkOutput, $checkCode);

    $actualQuota = trim(implode("\n", $checkOutput));

    if ($checkCode !== 0 || $actualQuota !== $quota) {
        return [
            "success" => false,
            "message" => "Storage quota verification failed."
        ];
    }

    return [
        "success" => true,
        "message" => "OK"
    ];
}


// ============================================
// VALIDATE USER AND PLAN
// ============================================

if (
    empty($name) ||
    empty($email) ||
    !isset($config["plans"][$plan])
) {

    $errorMessage = "Invalid user or subscription information.";

} else {

    $planConfig = $config["plans"][$plan];

    $quota = $planConfig["quota"];
    $group = $planConfig["group"];

    $encodedEmail = rawurlencode($email);

    $userUrl = $NEXTCLOUD_BASE_URL .
        "/ocs/v1.php/cloud/users/" . $encodedEmail;


    // ============================================
    // STEP 1: CHECK IF USER ALREADY EXISTS
    // ============================================

    $existingUser = ocsRequest(
        $userUrl,
        "GET",
        $ADMIN_USER,
        $ADMIN_PASS
    );

    if ($existingUser["success"]) {

        // Account already exists.
        // Do not change the existing password.

        $userGroups = $existingUser["data"]["groups"] ?? [];

    } elseif (in_array($existingUser["statusCode"], [101, 404], true)) {

        // Account does not exist. Create it.

        if (empty($password)) {

            $errorMessage = "A password is required to create your cloud account.";

        } else {

            $createUser = ocsRequest(
                $NEXTCLOUD_BASE_URL . "/ocs/v1.php/cloud/users",
                "POST",
                $ADMIN_USER,
                $ADMIN_PASS,
                [
                    "userid" => $email,
                    "password" => $password,
                    "displayName" => $name
                ]
            );

            if (!$createUser["success"]) {

                $errorMessage = "Could not create your cloud account: " .
                                $createUser["message"];

            } else {

                $userGroups = [];
            }
        }

    } else {

        $errorMessage = "Could not verify your Nextcloud account: " .
                        $existingUser["message"];
    }


    // ============================================
    // STEP 2: ASSIGN SUBSCRIPTION GROUP
    // ============================================

    if ($errorMessage === "") {

        if (!in_array($group, $userGroups, true)) {

            $addGroup = ocsRequest(
                $userUrl . "/groups",
                "POST",
                $ADMIN_USER,
                $ADMIN_PASS,
                [
                    "groupid" => $group
                ]
            );

            if (!$addGroup["success"]) {

                $errorMessage = "Your account exists, but the subscription group could not be assigned: " .
                                $addGroup["message"];
            }
        }
    }


    // ============================================
    // STEP 3: APPLY AND VERIFY STORAGE QUOTA
    // ============================================

    if ($errorMessage === "") {

        $setQuota = setNextcloudQuota($email, $quota);

        if (!$setQuota["success"]) {

            $errorMessage = "Your account and subscription group are ready, but the storage quota could not be applied: " .
                            $setQuota["message"];

        } else {

            $success = true;

            unset($_SESSION["pending_user"]);
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Payment Successful — MonkyBite</title>
<link rel="stylesheet" href="style.css">
</head>
<body>

<header>
  <a href="index.html" class="logo">
    <img src="logo.png" alt="MonkyBite Logo" />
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
  <a href="index.html" class="go-back">Home</a>
</div>

<div class="login-container" style="text-align: center;">

<?php if ($success): ?>

  <?php if ($plan === "free"): ?>

    <h2>Account Created Successfully!</h2>

    <p>Your MonkyBite account has been created successfully.</p>

    <p>Your Free plan with 5 GB of cloud storage is now active.</p>

    <p>You will be redirected to your cloud in 5 seconds...</p>

  <?php else: ?>

    <h2>Payment Successful!</h2>

    <p>Your MonkyBite account has been created or verified successfully.</p>

    <p>Your subscription plan and storage quota have been activated.</p>

    <p>You will be redirected to your cloud in 5 seconds...</p>

  <?php endif; ?>

  <a href="https://cloud.monkybite.com" class="email-login">
    Go to your Cloud
  </a>

  <script>
    setTimeout(function() {
        window.location.href = "https://cloud.monkybite.com";
    }, 5000);
  </script>


<?php else: ?>

  <h2>Account Setup Incomplete</h2>
  <p><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, "UTF-8"); ?></p>
  <p>Please contact MonkyBite support for assistance.</p>

<?php endif; ?>

</div>

<footer>
  <p>© 2025 MonkyBite</p>
</footer>

<script>
const hamburgerBtn = document.getElementById("hamburger-btn");
const mobileNav = document.getElementById("mobile-nav");

hamburgerBtn.addEventListener("click", () => {
    mobileNav.classList.toggle("hidden");
});
</script>

</body>
</html>
