<?php

require_once dirname(__DIR__) . "/includes/admin-auth.php";


/*
|--------------------------------------------------------------------------
| DELETE CURRENT DEVICE TOKEN
|--------------------------------------------------------------------------
*/

$cookie = $_COOKIE[ADMIN_REMEMBER_COOKIE] ?? "";

if ($cookie !== "" && strpos($cookie, ".") !== false) {

    $parts = explode(".", $cookie, 2);

    $selector = $parts[0];
    $validator = $parts[1];

    if (
        preg_match('/^[a-f0-9]{24}$/', $selector)
        &&
        preg_match('/^[a-f0-9]{64}$/', $validator)
    ) {

        try {

            $stmt = $pdo->prepare("
                DELETE FROM admin_remember_tokens
                WHERE selector = ?
                AND token_hash = ?
            ");

            $stmt->execute([
                $selector,
                hash("sha256", $validator)
            ]);

        } catch (PDOException $e) {

            error_log("Admin logout error: " . $e->getMessage());
        }
    }
}


/*
|--------------------------------------------------------------------------
| CLEAR REMEMBER COOKIE
|--------------------------------------------------------------------------
*/

admin_clear_remember_cookie();


/*
|--------------------------------------------------------------------------
| CLEAR SESSION
|--------------------------------------------------------------------------
*/

$_SESSION = [];

if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        [
            "expires" => time() - 42000,
            "path" => $params["path"],
            "domain" => $params["domain"],
            "secure" => $params["secure"],
            "httponly" => $params["httponly"],
            "samesite" => $params["samesite"] ?? "Lax"
        ]
    );
}

session_destroy();


/*
|--------------------------------------------------------------------------
| REDIRECT
|--------------------------------------------------------------------------
*/

header("Location: " . SITE_URL . "/admin/login.php");
exit;
