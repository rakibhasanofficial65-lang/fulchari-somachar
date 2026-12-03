<?php
declare(strict_types=1);

session_start();

require_once dirname(__DIR__) . "/config/config.php";
require_once dirname(__DIR__) . "/config/database.php";
require_once dirname(__DIR__) . "/includes/functions.php";

date_default_timezone_set("Asia/Dhaka");

// -----------------------------------------------------
// AUTHENTICATION
// -----------------------------------------------------
if (empty($_SESSION["admin_id"])) {
    header("Location: " . SITE_URL . "/admin/login.php");
    exit;
}

// -----------------------------------------------------
// CSRF
// -----------------------------------------------------
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["csrf_token"];

// -----------------------------------------------------
// HELPERS
// -----------------------------------------------------
if (!function_exists("e")) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
    }
}

function is_valid_https_url(string $url): bool
{
    if ($url === "" || !filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return $scheme === "https";
}

function is_valid_blob_image_url(string $url): bool
{
    return (bool)preg_match(
        '#^https://[a-z0-9-]+\.public\.blob\.vercel-storage\.com/.+$#i',
        $url
    );
}

// -----------------------------------------------------
// FORM DEFAULTS
// -----------------------------------------------------
$error = "";
$success = "";

$title = "";
$headline = "";
$category_id = 0;
$imageUrl = "";
$content = "";
$reporter = "";
$status = "draft";

$newsType = "standard";
$isSpecial = 0;
$videoUrl = "";
$sourceUrl = "";

// -----------------------------------------------------
// CATEGORIES
// -----------------------------------------------------
$categoryStmt = $pdo->query("
    SELECT id, name, slug
    FROM categories
    ORDER BY id ASC
");
$categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);

// -----------------------------------------------------
// FORM SUBMISSION
// -----------------------------------------------------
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
        $imageUrl = trim((string)($_POST["image_url"] ?? ""));
        $content = trim((string)($_POST["content"] ?? ""));
        $reporter = trim((string)($_POST["reporter"] ?? ""));
        $status = (string)($_POST["status"] ?? "draft");

        $newsType = (string)($_POST["news_type"] ?? "standard");
        $isSpecial = isset($_POST["is_special"]) ? 1 : 0;
        $videoUrl = trim((string)($_POST["video_url"] ?? ""));
        $sourceUrl = trim((string)($_POST["source_url"] ?? ""));

        // Basic validation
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

        // Image URL must be a public Vercel Blob URL when supplied.
        if ($error === "" && $imageUrl !== "" && !is_valid_blob_image_url($imageUrl)) {
            $error = "Invalid image URL. Vercel Blob image ব্যবহার করুন।";
        }

        // A Photo News item needs an uploaded image.
        if ($error === "" && $newsType === "photo" && $imageUrl === "") {
            $error = "Photo News-এর জন্য একটি ছবি Upload করুন।";
        }

        // A Video News item needs a valid HTTPS video URL.
        if ($error === "" && $newsType === "video") {
            if ($videoUrl === "" || !is_valid_https_url($videoUrl)) {
                $error = "Video News-এর জন্য সঠিক HTTPS Video URL দিন।";
            }
        }

        // Validate optional video URL if supplied for another type.
        if (
            $error === "" &&
            $videoUrl !== "" &&
            !is_valid_https_url($videoUrl)
        ) {
            $error = "Video URL অবশ্যই সঠিক HTTPS URL হতে হবে।";
        }

        // Validate optional original source URL.
        if (
            $error === "" &&
            $sourceUrl !== "" &&
            !is_valid_https_url($sourceUrl)
        ) {
            $error = "Source Link অবশ্যই সঠিক HTTPS URL হতে হবে।";
        }
        if ($error === "" && strlen($sourceUrl) > 1000) {
            $error = "Source Link সর্বোচ্চ 1000 characters হতে পারবে।";
        }

        // Verify selected category exists.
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

        // Generate a unique slug.
        if ($error === "") {
            $slug = create_slug($title);

            if ($slug === "") {
                $slug = "news-" . date("YmdHis");
            }

            $originalSlug = $slug;
            $counter = 1;

            $slugCheck = $pdo->prepare("
                SELECT id
                FROM news
                WHERE slug = ?
                LIMIT 1
            ");

            while (true) {
                $slugCheck->execute([$slug]);

                if (!$slugCheck->fetch(PDO::FETCH_ASSOC)) {
                    break;
                }

                $counter++;
                $slug = $originalSlug . "-" . $counter;
            }
        }

        // Insert the news item. view_count uses its database default (0).
        if ($error === "") {
            $publishedAt = ($status === "published")
                ? date("Y-m-d H:i:s")
                : null;

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO news
                    (
                        headline,
                        title,
                        slug,
                        category_id,
                        image,
                        video_url,
                        source_url,
                        content,
                        reporter,
                        status,
                        view_count,
                        news_type,
                        is_special,
                        published_at
                    )
                    VALUES
                    (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        0, ?, ?, ?
                    )
                ");

                $stmt->execute([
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
                    $publishedAt
                ]);

                $success = "সংবাদ সফলভাবে Save হয়েছে।";

                // Reset form values after a successful insert.
                $title = "";
                $headline = "";
                $category_id = 0;
                $imageUrl = "";
                $content = "";
                $reporter = "";
                $status = "draft";
                $newsType = "standard";
                $isSpecial = 0;
                $videoUrl = "";
                $sourceUrl = "";

                // Rotate CSRF token after successful submission.
                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
                $csrfToken = $_SESSION["csrf_token"];
            } catch (PDOException $e) {
                error_log("Fulchari Somachar add-news database error: " . $e->getMessage());
                $error = "সংবাদ Save করা যায়নি। Database Error হয়েছে।";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>নতুন সংবাদ - <?php echo e(SITE_NAME); ?></title>

    <link rel="stylesheet" href="<?php echo e(SITE_URL); ?>/assets/style.css">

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
            min-height: 260px;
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
            min-height: 50px;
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

        .image-upload-info {
            margin-top: 9px;
            padding: 11px 13px;
            border-left: 3px solid #b30000;
            background: #f8fafc;
            color: #475569;
            font-size: 13px;
            line-height: 1.7;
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

        .image-preview {
            display: block;
            max-width: 340px;
            max-height: 230px;
            margin-top: 14px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            object-fit: cover;
        }

        .hidden { display: none !important; }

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

        .btn-primary:hover { background: #8f0000; }

        .btn-secondary {
            background: #1f2937;
            color: #fff;
        }

        .btn-secondary:hover { background: #374151; }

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
        }
    </style>
</head>
<body>
<div class="admin-page">
    <header class="admin-header">
        <div class="container admin-header-inner">
            <div class="admin-logo"><?php echo e(SITE_NAME); ?> — Admin</div>

            <nav class="admin-user" aria-label="Admin navigation">
                <span><?php echo e($_SESSION["admin_name"] ?? "Admin"); ?></span>
                <a href="<?php echo e(SITE_URL); ?>/admin/index.php">Dashboard</a>
                <a href="<?php echo e(SITE_URL); ?>/admin/news-list.php">সকল সংবাদ</a>
                <a href="<?php echo e(SITE_URL); ?>/admin/logout.php">Logout</a>
            </nav>
        </div>
    </header>

    <main class="admin-content">
        <div class="container">
            <div class="admin-title">
                <h1>নতুন সংবাদ যোগ করুন</h1>
                <p>সংবাদ, ছবি/ভিডিও, বিশেষ সংবাদ এবং মূল সূত্রের তথ্য যুক্ত করুন।</p>
            </div>

            <?php if ($error !== ""): ?>
                <div class="alert alert-error" role="alert"><?php echo e($error); ?></div>
            <?php endif; ?>

            <?php if ($success !== ""): ?>
                <div class="alert alert-success" role="status"><?php echo e($success); ?></div>
            <?php endif; ?>

            <div class="news-form-box">
                <form method="POST" action="" enctype="multipart/form-data" id="add-news-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

                    <h2 class="form-section-title">সংবাদের মূল তথ্য</h2>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="title">সংবাদের Title *</label>
                            <input
                                type="text"
                                id="title"
                                name="title"
                                value="<?php echo e($title); ?>"
                                placeholder="সংবাদের মূল শিরোনাম"
                                maxlength="255"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="category_id">Category *</label>
                            <select id="category_id" name="category_id" required>
                                <option value="">-- Category নির্বাচন করুন --</option>
                                <?php foreach ($categories as $category): ?>
                                    <option
                                        value="<?php echo (int)$category["id"]; ?>"
                                        <?php echo $category_id === (int)$category["id"] ? "selected" : ""; ?>
                                    ><?php echo e($category["name"]); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="headline">Headline</label>
                        <input
                            type="text"
                            id="headline"
                            name="headline"
                            value="<?php echo e($headline); ?>"
                            placeholder="সংবাদের সংক্ষিপ্ত Headline"
                            maxlength="255"
                        >
                    </div>

                    <h2 class="form-section-title">News Type ও Special News</h2>

                    <div class="form-group">
                        <label>সংবাদের ধরন *</label>
                        <div class="news-type-options">
                            <label class="news-type-option">
                                <input type="radio" name="news_type" value="standard" <?php echo $newsType === "standard" ? "checked" : ""; ?>>
                                <span>সাধারণ সংবাদ</span>
                            </label>

                            <label class="news-type-option">
                                <input type="radio" name="news_type" value="video" <?php echo $newsType === "video" ? "checked" : ""; ?>>
                                <span>ভিডিও সংবাদ</span>
                            </label>

                            <label class="news-type-option">
                                <input type="radio" name="news_type" value="photo" <?php echo $newsType === "photo" ? "checked" : ""; ?>>
                                <span>ছবি সংবাদ</span>
                            </label>
                        </div>
                        <small class="form-help">ভিডিও সংবাদ নির্বাচন করলে Video URL দিতে হবে। ছবি সংবাদ নির্বাচন করলে ছবি Upload করতে হবে।</small>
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
                                <strong>Special News হিসেবে প্রকাশ করুন</strong>
                                <small>এটি চালু করলে সংবাদটি Special News বিভাগে দেখানোর জন্য চিহ্নিত হবে।</small>
                            </span>
                        </label>
                    </div>

                    <h2 class="form-section-title">ছবি ও ভিডিও</h2>

                    <div class="form-group">
                        <label for="image">সংবাদ ছবি</label>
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
                            value="<?php echo e($imageUrl); ?>"
                        >

                        <img
                            id="news-image-preview"
                            class="image-preview hidden"
                            src=""
                            alt="সংবাদ ছবির Preview"
                        >

                        <div class="image-upload-info">
                            JPG, PNG অথবা WebP ছবি Upload করুন। সর্বোচ্চ Image Size: <strong>40MB</strong>।
                            ছবি Vercel Blob Storage-এ Upload হবে।
                        </div>
                        <div id="blob-upload-status" class="blob-upload-status" data-upload-status="true" aria-live="polite"></div>
                        <progress id="blob-upload-progress" class="blob-upload-progress" data-upload-progress="true" max="100" value="0" style="display:none"></progress>
                    </div>

                    <div class="form-group">
                        <label for="video_url">Video URL</label>
                        <input
                            type="url"
                            id="video_url"
                            name="video_url"
                            value="<?php echo e($videoUrl); ?>"
                            placeholder="https://www.youtube.com/watch?v=..."
                        >
                        <small class="form-help">ভিডিও সংবাদ হলে HTTPS ভিডিও লিংক দিন। YouTube বা অন্য সমর্থিত ভিডিও URL ব্যবহার করতে পারেন।</small>
                    </div>

                    <div class="form-group">
                        <label for="source_url">মূল সংবাদসূত্রের লিংক (Source Link)</label>
                        <input
                            type="url"
                            id="source_url"
                            name="source_url"
                            value="<?php echo e($sourceUrl); ?>"
                            placeholder="https://original-source.example/news"
                        >
                        <small class="form-help">সংবাদটি যে মূল সংবাদমাধ্যম বা ওয়েবসাইট থেকে নেওয়া হয়েছে, তার লিংক দিন।</small>
                    </div>

                    <h2 class="form-section-title">সংবাদের বিস্তারিত</h2>

                    <div class="form-group">
                        <label for="content">সংবাদ Content *</label>
                        <textarea
                            id="content"
                            name="content"
                            placeholder="এখানে বিস্তারিত সংবাদ লিখুন..."
                            required
                        ><?php echo e($content); ?></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="reporter">Reporter</label>
                            <input
                                type="text"
                                id="reporter"
                                name="reporter"
                                value="<?php echo e($reporter); ?>"
                                placeholder="সাংবাদিকের নাম"
                                maxlength="100"
                            >
                        </div>

                        <div class="form-group">
                            <label for="status">প্রকাশের Status</label>
                            <select id="status" name="status">
                                <option value="draft" <?php echo $status === "draft" ? "selected" : ""; ?>>Draft</option>
                                <option value="published" <?php echo $status === "published" ? "selected" : ""; ?>>Published</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="save-news-button">সংবাদ Save করুন</button>
                        <a href="<?php echo e(SITE_URL); ?>/admin/index.php" class="btn btn-secondary">Dashboard</a>
                        <a href="<?php echo e(SITE_URL); ?>/admin/news-list.php" class="btn btn-secondary">সকল সংবাদ</a>
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>

<script>
(function () {
    "use strict";

    const form = document.getElementById("add-news-form");
    const fileInput = document.getElementById("image");
    const imageUrlInput = document.getElementById("image_url");
    const preview = document.getElementById("news-image-preview");
    const statusBox = document.getElementById("blob-upload-status");
    const progress = document.getElementById("blob-upload-progress");
    const saveButton = document.getElementById("save-news-button");

    // Preview the selected image immediately.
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
        });
    }

    // Existing app.js handles the Vercel Blob upload.
    // This guard prevents submitting while its upload is still in progress.
    if (form) {
        form.addEventListener("submit", function (event) {
            const selectedFile = fileInput && fileInput.files && fileInput.files[0];
            const uploadedUrl = imageUrlInput ? imageUrlInput.value.trim() : "";

            if (selectedFile && !uploadedUrl) {
                event.preventDefault();
                statusBox.textContent = "ছবি Upload সম্পন্ন হয়নি। Upload শেষ হলে আবার Save করুন।";
                statusBox.className = "blob-upload-status upload-error";
                if (progress) progress.classList.remove("hidden");
                return;
            }

            if (saveButton) {
                saveButton.disabled = true;
                saveButton.textContent = "Saving...";
            }
        });
    }
})();
</script>

<script src="<?php echo e(SITE_URL); ?>/app.js" defer></script>
</body>
</html>
