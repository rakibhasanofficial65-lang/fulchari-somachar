<?php
declare(strict_types=1);

session_start();

require_once dirname(__DIR__) . "/config/config.php";
require_once dirname(__DIR__) . "/config/database.php";
require_once dirname(__DIR__) . "/includes/functions.php";

date_default_timezone_set("Asia/Dhaka");


// =====================================================
// AUTHENTICATION
// =====================================================

if (empty($_SESSION["admin_id"])) {
    header("Location: " . SITE_URL . "/admin/login.php");
    exit;
}


// =====================================================
// HELPERS
// =====================================================

if (!function_exists("e")) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
    }
}

function edit_news_valid_https_url(string $url): bool
{
    if ($url === "" || !filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    return strtolower((string)parse_url($url, PHP_URL_SCHEME)) === "https";
}

function edit_news_valid_blob_url(string $url): bool
{
    return (bool)preg_match(
        '#^https://[a-z0-9-]+\.public\.blob\.vercel-storage\.com/.+$#i',
        $url
    );
}


// =====================================================
// CSRF
// =====================================================

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];


// =====================================================
// GET NEWS ID
// =====================================================

$newsId = (int)($_GET["id"] ?? 0);

if ($newsId <= 0) {
    header("Location: " . SITE_URL . "/admin/news-list.php");
    exit;
}


// =====================================================
// GET NEWS
// =====================================================

$stmt = $pdo->prepare("
    SELECT *
    FROM news
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$newsId]);

$news = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$news) {
    http_response_code(404);
    exit("সংবাদ পাওয়া যায়নি।");
}


// =====================================================
// FORM DEFAULTS
// =====================================================

$error = "";
$success = "";

$title = (string)$news["title"];
$headline = (string)($news["headline"] ?? "");
$category_id = (int)$news["category_id"];
$content = (string)$news["content"];
$reporter = (string)($news["reporter"] ?? "");
$status = (string)$news["status"];

$currentImage = (string)($news["image"] ?? "");

$newsType = (string)($news["news_type"] ?? "standard");
$isSpecial = (int)($news["is_special"] ?? 0);

$videoUrl = (string)($news["video_url"] ?? "");
$sourceUrl = (string)($news["source_url"] ?? "");


// =====================================================
// GET CATEGORIES
// =====================================================

$categoryStmt = $pdo->query("
    SELECT id, name, slug
    FROM categories
    ORDER BY id ASC
");

$categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);


// =====================================================
// HANDLE FORM SUBMISSION
// =====================================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submittedToken = (string)($_POST["csrf_token"] ?? "");

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $submittedToken)
    ) {
        $error = "Security verification failed. আবার চেষ্টা করুন।";

    } else {

        $title = trim((string)($_POST["title"] ?? ""));
        $headline = trim((string)($_POST["headline"] ?? ""));
        $category_id = (int)($_POST["category_id"] ?? 0);
        $content = trim((string)($_POST["content"] ?? ""));
        $reporter = trim((string)($_POST["reporter"] ?? ""));
        $status = (string)($_POST["status"] ?? "draft");

        $newsType = (string)($_POST["news_type"] ?? "standard");

        $isSpecial = isset($_POST["is_special"]) ? 1 : 0;

        $imageUrl = trim((string)($_POST["image_url"] ?? $currentImage));

        $videoUrl = trim((string)($_POST["video_url"] ?? ""));
        $sourceUrl = trim((string)($_POST["source_url"] ?? ""));

        $removeImage = isset($_POST["remove_image"]);

        // ---------------------------------------------
        // BASIC VALIDATION
        // ---------------------------------------------

        if ($title === "") {
            $error = "সংবাদের Title দিন।";

        } elseif ($category_id <= 0) {
            $error = "একটি Category নির্বাচন করুন।";

        } elseif ($content === "") {
            $error = "সংবাদের Content লিখুন।";

        } elseif (!in_array($status, ["draft", "published"], true)) {
            $error = "Invalid status.";

        } elseif (!in_array($newsType, ["standard", "video", "photo"], true)) {
            $error = "News Type সঠিকভাবে নির্বাচন করুন।";
        }


        // ---------------------------------------------
        // IMAGE VALIDATION
        // ---------------------------------------------

        if (
            $error === "" &&
            $imageUrl !== "" &&
            !edit_news_valid_blob_url($imageUrl)
        ) {
            $error = "Invalid image URL. Vercel Blob image ব্যবহার করুন।";
        }


        // ---------------------------------------------
        // REMOVE IMAGE
        // ---------------------------------------------

        if ($error === "" && $removeImage) {
            $imageUrl = "";
        }


        // ---------------------------------------------
        // PHOTO NEWS VALIDATION
        // ---------------------------------------------

        if (
            $error === "" &&
            $newsType === "photo" &&
            $imageUrl === ""
        ) {
            $error = "Photo News-এর জন্য একটি ছবি Upload করুন।";
        }


        // ---------------------------------------------
        // VIDEO URL VALIDATION
        // ---------------------------------------------

        if (
            $error === "" &&
            $newsType === "video"
        ) {
            if (
                $videoUrl === "" ||
                !edit_news_valid_https_url($videoUrl)
            ) {
                $error = "Video News-এর জন্য সঠিক HTTPS Video URL দিন।";
            }
        }

        if (
            $error === "" &&
            $videoUrl !== "" &&
            !edit_news_valid_https_url($videoUrl)
        ) {
            $error = "Video URL অবশ্যই সঠিক HTTPS URL হতে হবে।";
        }

        if ($error === "" && strlen($videoUrl) > 500) {
            $error = "Video URL সর্বোচ্চ 500 characters হতে পারবে।";
        }


        // ---------------------------------------------
        // SOURCE URL VALIDATION
        // ---------------------------------------------

        if (
            $error === "" &&
            $sourceUrl !== "" &&
            !edit_news_valid_https_url($sourceUrl)
        ) {
            $error = "Source Link অবশ্যই সঠিক HTTPS URL হতে হবে।";
        }

        if ($error === "" && strlen($sourceUrl) > 1000) {
            $error = "Source Link সর্বোচ্চ 1000 characters হতে পারবে।";
        }


        // ---------------------------------------------
        // CATEGORY VALIDATION
        // ---------------------------------------------

        if ($error === "") {

            $categoryCheck = $pdo->prepare("
                SELECT id
                FROM categories
                WHERE id = ?
                LIMIT 1
            ");

            $categoryCheck->execute([$category_id]);

            if (!$categoryCheck->fetch(PDO::FETCH_ASSOC)) {
                $error = "নির্বাচিত Category পাওয়া যায়নি।";
            }
        }


        // ---------------------------------------------
        // IMAGE UPLOAD STATE
        // ---------------------------------------------

        if ($error === "" && !$removeImage && $imageUrl === "") {
            $imageUrl = "";
        }


        // ---------------------------------------------
        // CREATE UNIQUE SLUG
        // ---------------------------------------------

        if ($error === "") {

            $slug = create_slug($title);

            // Keep a usable slug if the title has no
            // supported ASCII characters.
            if ($slug === "") {
                $slug = "news-" . $newsId;
            }

            $originalSlug = $slug;
            $counter = 1;

            $slugCheck = $pdo->prepare("
                SELECT id
                FROM news
                WHERE slug = ?
                AND id != ?
                LIMIT 1
            ");

            while (true) {

                $slugCheck->execute([
                    $slug,
                    $newsId
                ]);

                if (!$slugCheck->fetch(PDO::FETCH_ASSOC)) {
                    break;
                }

                $counter++;

                $slug = $originalSlug . "-" . $counter;
            }
        }


        // ---------------------------------------------
        // PUBLISHED DATE
        // ---------------------------------------------

        if ($error === "") {

            if ($status === "published") {

                if (
                    !empty($news["published_at"]) &&
                    $news["status"] === "published"
                ) {
                    $publishedAt = $news["published_at"];

                } else {
                    $publishedAt = date("Y-m-d H:i:s");
                }

            } else {

                $publishedAt = null;
            }


            // -----------------------------------------
            // UPDATE NEWS
            // -----------------------------------------

            try {

                $updateStmt = $pdo->prepare("
                    UPDATE news
                    SET
                        headline = ?,
                        title = ?,
                        slug = ?,
                        category_id = ?,
                        image = ?,
                        video_url = ?,
                        source_url = ?,
                        content = ?,
                        reporter = ?,
                        status = ?,
                        news_type = ?,
                        is_special = ?,
                        published_at = ?,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");

                $updateStmt->execute([

                    $headline !== "" ? $headline : null,

                    $title,

                    $slug,

                    $category_id,

                    $imageUrl !== "" ? $imageUrl : null,

                    $videoUrl !== "" ? $videoUrl : null,

                    $sourceUrl !== "" ? $sourceUrl : null,

                    $content,

                    $reporter !== "" ? $reporter : null,

                    $status,

                    $newsType,

                    $isSpecial,

                    $publishedAt,

                    $newsId

                ]);


                // -------------------------------------
                // UPDATE LOCAL VALUES
                // -------------------------------------

                $news["title"] = $title;
                $news["headline"] = $headline;
                $news["slug"] = $slug;
                $news["category_id"] = $category_id;
                $news["image"] = $imageUrl;
                $news["video_url"] = $videoUrl;
                $news["source_url"] = $sourceUrl;
                $news["content"] = $content;
                $news["reporter"] = $reporter;
                $news["status"] = $status;
                $news["news_type"] = $newsType;
                $news["is_special"] = $isSpecial;
                $news["published_at"] = $publishedAt;

                $currentImage = $imageUrl;

                $success = "সংবাদ সফলভাবে Update হয়েছে।";

                // Rotate CSRF token.
                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
                $csrfToken = $_SESSION["csrf_token"];

            } catch (PDOException $e) {

                error_log(
                    "Fulchari Somachar edit-news error: " .
                    $e->getMessage()
                );

                $error = "সংবাদ Update করা যায়নি। Database Error হয়েছে।";
            }
        }
    }
}


// =====================================================
// IMAGE PREVIEW URL
// =====================================================

$imagePreviewUrl = "";

if ($currentImage !== "") {
    $imagePreviewUrl = image_url($currentImage);
}

?>

<!DOCTYPE html>
<html lang="bn">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        সংবাদ Edit - <?php echo e(SITE_NAME); ?>
    </title>

    <link
        rel="stylesheet"
        href="<?php echo e(SITE_URL); ?>/assets/style.css"
    >

    <style>

        .admin-page {
            min-height: 100vh;
            padding-bottom: 50px;
            background: #f4f5f7;
        }

        .admin-header {
            padding: 18px 0;
            color: #fff;
            background: #111827;
        }

        .admin-header-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
        }

        .admin-logo {
            font-size: 23px;
            font-weight: 800;
        }

        .admin-user {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            font-size: 14px;
        }

        .admin-user a {
            color: #fff;
            text-decoration: none;
        }

        .admin-user a:hover {
            color: #fbbf24;
        }

        .admin-content {
            padding: 32px 0;
        }

        .admin-title {
            margin-bottom: 22px;
        }

        .admin-title h1 {
            margin: 0 0 7px;
            color: #111827;
            font-size: 29px;
        }

        .admin-title p {
            margin: 0;
            color: #6b7280;
        }

        .news-form-box {
            padding: 28px;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 8px 28px rgba(15, 23, 42, .05);
        }

        .form-section-title {
            margin: 8px 0 18px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e5e7eb;
            color: #111827;
            font-size: 18px;
        }

        .form-group {
            min-width: 0;
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #263244;
            font-weight: 700;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            box-sizing: border-box;
            width: 100%;
            padding: 12px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: #fff;
            color: #111827;
            font: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: 0;
            border-color: #b30000;
            box-shadow: 0 0 0 3px rgba(179, 0, 0, .09);
        }

        .form-group textarea {
            min-height: 280px;
            resize: vertical;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .form-help {
            display: block;
            margin-top: 6px;
            color: #64748b;
            font-size: 13px;
            line-height: 1.6;
        }

        .alert {
            margin-bottom: 20px;
            padding: 13px 16px;
            border-radius: 7px;
            line-height: 1.6;
        }

        .alert-error {
            border: 1px solid #fecaca;
            background: #fef2f2;
            color: #991b1b;
        }

        .alert-success {
            border: 1px solid #bbf7d0;
            background: #f0fdf4;
            color: #166534;
        }

        .news-type-options {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .news-type-option {
            display: flex;
            align-items: center;
            gap: 9px;
            min-height: 48px;
            padding: 12px;
            border: 1px solid #dbe2ea;
            border-radius: 8px;
            background: #f8fafc;
            cursor: pointer;
        }

        .news-type-option input {
            width: auto;
            margin: 0;
            accent-color: #b30000;
        }

        .special-toggle {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            padding: 15px;
            border: 1px solid #f4d28a;
            border-radius: 8px;
            background: #fffbeb;
        }

        .special-toggle input {
            width: auto;
            margin-top: 4px;
            accent-color: #b45309;
        }

        .special-toggle strong {
            display: block;
            color: #92400e;
        }

        .special-toggle small {
            display: block;
            margin-top: 4px;
            color: #92400e;
            line-height: 1.5;
        }

        .current-image-box {
            margin-top: 12px;
            padding: 14px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #f8fafc;
        }

        .current-image {
            display: block;
            max-width: 340px;
            max-height: 230px;
            margin: 12px 0;
            border-radius: 8px;
            object-fit: cover;
        }

        .remove-image-label {
            display: flex !important;
            align-items: center;
            gap: 9px;
            color: #b30000;
            font-weight: 600 !important;
        }

        .remove-image-label input {
            width: auto;
        }

        .image-preview {
            display: block;
            max-width: 340px;
            max-height: 230px;
            margin-top: 12px;
            border-radius: 8px;
            object-fit: cover;
        }

        .blob-upload-status {
            margin-top: 9px;
            font-size: 13px;
            font-weight: 600;
        }

        .upload-processing { color: #92400e; }
        .upload-success { color: #166534; }
        .upload-error { color: #991b1b; }

        .blob-upload-progress {
            width: 100%;
            height: 8px;
            margin-top: 8px;
        }

        .hidden {
            display: none !important;
        }

        .form-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 11px;
            margin-top: 8px;
        }

        .btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            min-height: 44px;
            padding: 11px 19px;
            border: 0;
            border-radius: 7px;
            cursor: pointer;
            font: inherit;
            font-weight: 700;
            text-decoration: none;
        }

        .btn-primary {
            background: #b30000;
            color: #fff;
        }

        .btn-primary:hover {
            background: #8f0000;
        }

        .btn-secondary {
            background: #1f2937;
            color: #fff;
        }

        .btn-view {
            background: #176b2c;
            color: #fff;
        }

        @media (max-width: 700px) {

            .admin-header-inner {
                flex-direction: column;
                text-align: center;
            }

            .admin-user {
                justify-content: center;
            }

            .admin-content {
                padding: 22px 0;
            }

            .news-form-box {
                padding: 19px;
            }

            .form-row,
            .news-type-options {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .news-type-options {
                gap: 9px;
            }

            .form-actions {
                flex-direction: column;
                align-items: stretch;
            }

            .form-actions .btn {
                width: 100%;
                box-sizing: border-box;
            }

            .current-image,
            .image-preview {
                width: 100%;
                height: auto;
            }
        }

    </style>

</head>

<body>

<div class="admin-page">

    <header class="admin-header">

        <div class="container admin-header-inner">

            <div class="admin-logo">
                <?php echo e(SITE_NAME); ?> — Admin
            </div>

            <nav class="admin-user">

                <span>
                    <?php echo e($_SESSION["admin_name"] ?? "Admin"); ?>
                </span>

                <a href="<?php echo e(SITE_URL); ?>/admin/index.php">
                    Dashboard
                </a>

                <a href="<?php echo e(SITE_URL); ?>/admin/news-list.php">
                    সকল সংবাদ
                </a>

                <a href="<?php echo e(SITE_URL); ?>/admin/logout.php">
                    Logout
                </a>

            </nav>

        </div>

    </header>


    <main class="admin-content">

        <div class="container">

            <div class="admin-title">

                <h1>সংবাদ Edit করুন</h1>

                <p>
                    সংবাদ, ছবি, ভিডিও, Special News এবং Source Link Update করুন।
                </p>

            </div>


            <?php if ($error !== ""): ?>

                <div class="alert alert-error" role="alert">
                    <?php echo e($error); ?>
                </div>

            <?php endif; ?>


            <?php if ($success !== ""): ?>

                <div class="alert alert-success" role="status">
                    <?php echo e($success); ?>
                </div>

            <?php endif; ?>


            <div class="news-form-box">

                <form
                    method="POST"
                    action=""
                    enctype="multipart/form-data"
                    id="edit-news-form"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo e($csrfToken); ?>"
                    >


                    <h2 class="form-section-title">
                        সংবাদের মূল তথ্য
                    </h2>


                    <div class="form-row">

                        <div class="form-group">

                            <label for="title">
                                সংবাদের Title *
                            </label>

                            <input
                                type="text"
                                id="title"
                                name="title"
                                value="<?php echo e($title); ?>"
                                maxlength="255"
                                required
                            >

                        </div>


                        <div class="form-group">

                            <label for="category_id">
                                Category *
                            </label>

                            <select
                                id="category_id"
                                name="category_id"
                                required
                            >

                                <option value="">
                                    -- Category নির্বাচন করুন --
                                </option>

                                <?php foreach ($categories as $category): ?>

                                    <option
                                        value="<?php echo (int)$category["id"]; ?>"
                                        <?php echo $category_id === (int)$category["id"] ? "selected" : ""; ?>
                                    >
                                        <?php echo e($category["name"]); ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    </div>


                    <div class="form-group">

                        <label for="headline">
                            Headline
                        </label>

                        <input
                            type="text"
                            id="headline"
                            name="headline"
                            value="<?php echo e($headline); ?>"
                            maxlength="255"
                            placeholder="সংবাদের সংক্ষিপ্ত Headline"
                        >

                    </div>


                    <h2 class="form-section-title">
                        News Type ও Special News
                    </h2>


                    <div class="form-group">

                        <label>সংবাদের ধরন *</label>

                        <div class="news-type-options">

                            <label class="news-type-option">

                                <input
                                    type="radio"
                                    name="news_type"
                                    value="standard"
                                    <?php echo $newsType === "standard" ? "checked" : ""; ?>
                                >

                                <span>সাধারণ সংবাদ</span>

                            </label>


                            <label class="news-type-option">

                                <input
                                    type="radio"
                                    name="news_type"
                                    value="video"
                                    <?php echo $newsType === "video" ? "checked" : ""; ?>
                                >

                                <span>ভিডিও সংবাদ</span>

                            </label>


                            <label class="news-type-option">

                                <input
                                    type="radio"
                                    name="news_type"
                                    value="photo"
                                    <?php echo $newsType === "photo" ? "checked" : ""; ?>
                                >

                                <span>ছবি সংবাদ</span>

                            </label>

                        </div>

                        <small class="form-help">
                            ভিডিও সংবাদ হলে Video URL এবং ছবি সংবাদ হলে একটি ছবি প্রয়োজন।
                        </small>

                    </div>


                    <div class="form-group">

                        <label class="special-toggle" for="is_special">

                            <input
                                type="checkbox"
                                id="is_special"
                                name="is_special"
                                value="1"
                                <?php echo $isSpecial ? "checked" : ""; ?>
                            >

                            <span>

                                <strong>
                                    Special News হিসেবে প্রকাশ করুন
                                </strong>

                                <small>
                                    এটি চালু করলে সংবাদটি Special News বিভাগে দেখানোর জন্য চিহ্নিত হবে।
                                </small>

                            </span>

                        </label>

                    </div>


                    <h2 class="form-section-title">
                        ছবি ও ভিডিও
                    </h2>


                    <div class="form-group">

                        <label for="image">
                            সংবাদ ছবি
                        </label>

                        <input
                            type="file"
                            id="image"
                            name="image"
                            accept="image/jpeg,image/png,image/webp"
                            data-blob-upload
                            data-preview="news-image-preview"
                        >

                        <input
                            type="hidden"
                            name="image_url"
                            id="image_url"
                            value="<?php echo e($currentImage); ?>"
                        >


                        <?php if ($imagePreviewUrl !== ""): ?>

                            <div class="current-image-box">

                                <strong>বর্তমান ছবি:</strong>

                                <img
                                    src="<?php echo e($imagePreviewUrl); ?>"
                                    alt="<?php echo e($title); ?>"
                                    class="current-image"
                                    id="news-image-preview"
                                >

                                <label class="remove-image-label">

                                    <input
                                        type="checkbox"
                                        name="remove_image"
                                        value="1"
                                        id="remove_image"
                                    >

                                    বর্তমান ছবি Remove করুন

                                </label>

                            </div>

                        <?php else: ?>

                            <img
                                id="news-image-preview"
                                class="image-preview hidden"
                                src=""
                                alt="সংবাদ ছবির Preview"
                            >

                        <?php endif; ?>


                        <div class="form-help">
                            JPG, PNG অথবা WebP। সর্বোচ্চ 40MB।
                            নতুন ছবি Vercel Blob Storage-এ Upload হবে।
                        </div>

                        <div
                            id="blob-upload-status"
                            class="blob-upload-status"
                            data-upload-status="true"
                            aria-live="polite"
                        ></div>

                        <progress
                            id="blob-upload-progress"
                            class="blob-upload-progress"
                            data-upload-progress="true"
                            max="100"
                            value="0"
                            style="display:none"
                        ></progress>

                    </div>


                    <div class="form-group">

                        <label for="video_url">
                            Video URL
                        </label>

                        <input
                            type="url"
                            id="video_url"
                            name="video_url"
                            value="<?php echo e($videoUrl); ?>"
                            maxlength="500"
                            placeholder="https://www.youtube.com/watch?v=..."
                        >

                        <small class="form-help">
                            YouTube, Vimeo অথবা সরাসরি HTTPS ভিডিও URL দিন।
                        </small>

                    </div>


                    <div class="form-group">

                        <label for="source_url">
                            মূল সংবাদসূত্রের লিংক (Source Link)
                        </label>

                        <input
                            type="url"
                            id="source_url"
                            name="source_url"
                            value="<?php echo e($sourceUrl); ?>"
                            maxlength="1000"
                            placeholder="https://original-source.example/news"
                        >

                    </div>


                    <h2 class="form-section-title">
                        সংবাদের বিস্তারিত
                    </h2>


                    <div class="form-group">

                        <label for="content">
                            সংবাদ Content *
                        </label>

                        <textarea
                            id="content"
                            name="content"
                            required
                        ><?php echo e($content); ?></textarea>

                    </div>


                    <div class="form-row">

                        <div class="form-group">

                            <label for="reporter">
                                Reporter
                            </label>

                            <input
                                type="text"
                                id="reporter"
                                name="reporter"
                                value="<?php echo e($reporter); ?>"
                                maxlength="100"
                                placeholder="সাংবাদিকের নাম"
                            >

                        </div>


                        <div class="form-group">

                            <label for="status">
                                প্রকাশের Status
                            </label>

                            <select id="status" name="status">

                                <option
                                    value="draft"
                                    <?php echo $status === "draft" ? "selected" : ""; ?>
                                >
                                    Draft
                                </option>

                                <option
                                    value="published"
                                    <?php echo $status === "published" ? "selected" : ""; ?>
                                >
                                    Published
                                </option>

                            </select>

                        </div>

                    </div>


                    <div class="form-actions">

                        <button
                            type="submit"
                            class="btn btn-primary"
                            id="save-news-button"
                        >
                            Update করুন
                        </button>


                        <a
                            href="<?php echo e(SITE_URL); ?>/admin/news-list.php"
                            class="btn btn-secondary"
                        >
                            News List
                        </a>


                        <a
                            href="<?php echo e(news_url($news["slug"])); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn btn-view"
                        >
                            সংবাদ দেখুন
                        </a>

                    </div>

                </form>

            </div>

        </div>

    </main>

</div>


<script>
(function () {

    "use strict";

    const form = document.getElementById("edit-news-form");
    const fileInput = document.getElementById("image");
    const imageUrlInput = document.getElementById("image_url");
    const preview = document.getElementById("news-image-preview");
    const statusBox = document.getElementById("blob-upload-status");
    const saveButton = document.getElementById("save-news-button");
    const removeImage = document.getElementById("remove_image");

    if (fileInput) {

        fileInput.addEventListener("change", function () {

            const file = fileInput.files && fileInput.files[0];

            if (!file) return;

            if (!["image/jpeg", "image/png", "image/webp"].includes(file.type)) {

                statusBox.textContent = "শুধু JPG, PNG অথবা WebP ছবি Upload করা যাবে।";
                statusBox.className = "blob-upload-status upload-error";

                fileInput.value = "";

                return;
            }

            if (file.size > 40 * 1024 * 1024) {

                statusBox.textContent = "ছবির Size সর্বোচ্চ 40MB হতে পারবে।";
                statusBox.className = "blob-upload-status upload-error";

                fileInput.value = "";

                return;
            }

            const localPreview = URL.createObjectURL(file);

            preview.src = localPreview;
            preview.classList.remove("hidden");

            if (removeImage) {
                removeImage.checked = false;
            }

            if (imageUrlInput) {
                imageUrlInput.value = "";
            }

            statusBox.textContent = "ছবি Upload করার জন্য প্রস্তুত।";
            statusBox.className = "blob-upload-status";

        });

    }


    if (removeImage) {

        removeImage.addEventListener("change", function () {

            if (removeImage.checked) {

                if (imageUrlInput) {
                    imageUrlInput.value = "";
                }

                if (preview) {
                    preview.classList.add("hidden");
                }

            } else if (imageUrlInput && imageUrlInput.value !== "") {

                if (preview) {
                    preview.src = imageUrlInput.value;
                    preview.classList.remove("hidden");
                }

            }

        });

    }


    if (form) {

        form.addEventListener("submit", function (event) {

            const selectedFile =
                fileInput && fileInput.files && fileInput.files[0];

            const uploadedUrl =
                imageUrlInput ? imageUrlInput.value.trim() : "";

            if (selectedFile && !uploadedUrl) {

                event.preventDefault();

                statusBox.textContent =
                    "ছবি Upload সম্পন্ন হয়নি। Upload শেষ হলে আবার Update করুন।";

                statusBox.className =
                    "blob-upload-status upload-error";

                return;
            }

            if (saveButton) {

                saveButton.disabled = true;
                saveButton.textContent = "Updating...";

            }

        });

    }

})();
</script>

<script src="<?php echo e(SITE_URL); ?>/app.js" defer></script>

</body>
</html>
