<?php

define("SITE_NAME", "ফুলছড়ি সমাচার");

/*
|--------------------------------------------------------------------------
| Site URL
|--------------------------------------------------------------------------
*/

if (
    isset($_SERVER["HTTP_HOST"]) &&
    (
        $_SERVER["HTTP_HOST"] === "localhost" ||
        strpos($_SERVER["HTTP_HOST"], "localhost:") === 0
    )
) {

    $siteUrl = "http://localhost/fulchari-somachar";

} else {

    // Vercel Production Domain
    $siteUrl = "https://fulchari-somachar.vercel.app";
}

define("SITE_URL", rtrim($siteUrl, "/"));
