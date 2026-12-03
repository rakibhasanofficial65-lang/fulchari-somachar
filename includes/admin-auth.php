<?php

/*
|--------------------------------------------------------------------------
| FULCHARI SOMACHAR - ADMIN PERSISTENT AUTH
|--------------------------------------------------------------------------
*/

require_once dirname(__DIR__) . "/config/config.php";
require_once dirname(__DIR__) . "/config/database.php";


/*
|--------------------------------------------------------------------------
| COOKIE SECURITY
|--------------------------------------------------------------------------
*/

$isSecure = (
    (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
    ||
    (!empty($_SERVER["HTTP_X_FORWARDED_PROTO"])
        && strtolower($_SERVER["HTTP_X_FORWARDED_PROTO"]) === "https")
);


/*
|--------------------------------------------------------------------------
| SESSION START
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => $isSecure,
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}


/*
|--------------------------------------------------------------------------
| REMEMBER COOKIE SETTINGS
|--------------------------------------------------------------------------
*/

define("ADMIN_REMEMBER_COOKIE", "fulchari_admin_remember");

define("ADMIN_REMEMBER_DAYS", 365);


/*
|--------------------------------------------------------------------------
| SET REMEMBER COOKIE
|--------------------------------------------------------------------------
*/

function admin_set_remember_cookie($value, $expires)
{
    global $isSecure;

    setcookie(
        ADMIN_REMEMBER_COOKIE,
        $value,
        [
            "expires" => $expires,
            "path" => "/",
            "secure" => $isSecure,
            "httponly" => true,
            "samesite" => "Lax"
        ]
    );
}


/*
|--------------------------------------------------------------------------
| CLEAR REMEMBER COOKIE
|--------------------------------------------------------------------------
*/

function admin_clear_remember_cookie()
{
    global $isSecure;

    setcookie(
        ADMIN_REMEMBER_COOKIE,
        "",
        [
            "expires" => time() - 3600,
            "path" => "/",
            "secure" => $isSecure,
            "httponly" => true,
            "samesite" => "Lax"
        ]
    );

    unset($_COOKIE[ADMIN_REMEMBER_COOKIE]);
}


/*
|--------------------------------------------------------------------------
| RESTORE ADMIN LOGIN
|--------------------------------------------------------------------------
*/

function admin_restore_login()
{
    global $pdo;

    if (!empty($_SESSION["admin_id"])) {
        return;
    }

    $cookie = $_COOKIE[ADMIN_REMEMBER_COOKIE] ?? "";

    if ($cookie === "" || strpos($cookie, ".") === false) {
        return;
    }

    $parts = explode(".", $cookie, 2);

    $selector = $parts[0];
    $validator = $parts[1];

    if (
        !preg_match('/^[a-f0-9]{24}$/', $selector)
        ||
        !preg_match('/^[a-f0-9]{64}$/', $validator)
    ) {
        admin_clear_remember_cookie();
        return;
    }

    try {

        $stmt = $pdo->prepare("
            SELECT
                id,
                user_id,
                token_hash,
                expires_at
            FROM admin_remember_tokens
            WHERE selector = ?
            AND expires_at > NOW()
            LIMIT 1
        ");

        $stmt->execute([$selector]);

        $token = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$token
            ||
            !hash_equals(
                $token["token_hash"],
                hash("sha256", $validator)
            )
        ) {

            admin_clear_remember_cookie();
            return;
        }


        /*
        |--------------------------------------------------------------------------
        | GET ADMIN USER
        |--------------------------------------------------------------------------
        */

        $userStmt = $pdo->prepare("
            SELECT id, name, username
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $userStmt->execute([$token["user_id"]]);

        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {

            $delete = $pdo->prepare("
                DELETE FROM admin_remember_tokens
                WHERE selector = ?
            ");

            $delete->execute([$selector]);

            admin_clear_remember_cookie();
            return;
        }


        /*
        |--------------------------------------------------------------------------
        | RESTORE SESSION
        |--------------------------------------------------------------------------
        */

        session_regenerate_id(true);

        $_SESSION["admin_id"] = $user["id"];
        $_SESSION["admin_name"] = $user["name"];
        $_SESSION["admin_username"] = $user["username"];


        /*
        |--------------------------------------------------------------------------
        | EXTEND REMEMBER LOGIN BY 365 DAYS
        |--------------------------------------------------------------------------
        */

        $newExpiry = time() + (
            ADMIN_REMEMBER_DAYS * 24 * 60 * 60
        );

        $expiryDate = date("Y-m-d H:i:s", $newExpiry);

        $update = $pdo->prepare("
            UPDATE admin_remember_tokens
            SET
                expires_at = ?,
                last_used_at = NOW()
            WHERE id = ?
        ");

        $update->execute([
            $expiryDate,
            $token["id"]
        ]);

        admin_set_remember_cookie(
            $selector . "." . $validator,
            $newExpiry
        );

    } catch (PDOException $e) {

        error_log("Admin remember login error: " . $e->getMessage());

        admin_clear_remember_cookie();
    }
}


/*
|--------------------------------------------------------------------------
| RUN LOGIN RESTORE
|--------------------------------------------------------------------------
*/

admin_restore_login();


/*
|--------------------------------------------------------------------------
| REQUIRE ADMIN LOGIN
|--------------------------------------------------------------------------
*/

function require_admin_login()
{
    if (empty($_SESSION["admin_id"])) {

        header("Location: " . SITE_URL . "/admin/login.php");
        exit;
    }
}
