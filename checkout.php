<?php
session_start();

$config = include __DIR__ . "/config.php";

$plan      = $_POST["plan"] ?? "";
$email     = trim($_POST["email"] ?? "");
$firstName = trim($_POST["first_name"] ?? "");
$lastName  = trim($_POST["last_name"] ?? "");
$name      = trim($firstName . " " . $lastName);
$password  = $_POST["password"] ?? "";
$confirm   = $_POST["confirm_password"] ?? "";

$allowedPlans = ["starter", "pro", "enterprise"];

if (
    $_SERVER["REQUEST_METHOD"] !== "POST" ||
    empty($email) ||
    empty($firstName) ||
    empty($lastName) ||
    empty($password) ||
    $password !== $confirm ||
    !in_array($plan, $allowedPlans, true)
) {
    die("Invalid registration information. Please try again.");
}

$_SESSION["checkout_user"] = [
    "name" => $name,
    "email" => $email,
    "password" => $password,
    "plan" => $plan
];
?>
  
