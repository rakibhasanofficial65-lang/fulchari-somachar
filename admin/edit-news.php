<?php
declare(strict_types=1);

session_start();

require_once dirname(__DIR__) . "/config/config.php";
require_once dirname(__DIR__) . "/config/database.php";
require_once dirname(__DIR__) . "/includes/functions.php";

date_default_timezone_set("Asia/Dhaka");

if (empty($_SESSION["admin_id"])) {
    header("Location: " . SITE_URL . "/admin/login.php");
    exit;
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

if (!function_exists("e")) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
    }
}

function fs_is_https_url(string $url): bool
{
    return $url !== ""
        && filter_var($url, FILTER_VALIDATE_URL)
        && strtolower((string)parse_url($url, PHP_URL_SCHEME)) === "https";
}

function fs_is_blob_url(string $url): bool
{
    return (bool)preg_match(
        '#^https://[a-z0-9-]+\.public\.blob\.vercel-storage\.com/.+$#i',
        $url
    );
}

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

$categoryStmt = $pdo->query("
    SELECT id, name
    FROM categories
    ORDER BY id ASC
");
$categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $postedToken = (string)($_POST["csrf_token"] ?? "");

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $postedToken)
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

        if ($title === "") {
            $error = "সংবাদের Title দিন।";
        } elseif ($category_id <= 0) {
            $error = "একটি Category নির্বাচন করুন।";
        } elseif ($content === "") {
            $error = "সংবাদের Content লিখুন।";
        } elseif (!in_array($status, ["draft", "published"], true)) {
            $error = "সঠিক Status নির্বাচন করুন।";
        } elseif (!in_array($newsType, ["standard", "video", "photo"], true)) {
            $error = "সঠিক News Type নির্বাচন করুন।";
        }

        if ($error === "" && $imageUrl !== "" && !fs_is_blob_url($imageUrl)) {
            $error = "ছবির URL সঠিক নয়। Vercel Blob থেকে Upload করুন।";
        }

        if ($error === "" && $newsType === "photo" && $imageUrl === "") {
            $error = "Photo News-এর জন্য একটি ছবি Upload করুন।";
        }

        if (
            $error === "" &&
            $newsType === "video" &&
            !fs_is_https_url($videoUrl)
        ) {
            $error = "Video News-এর জন্য সঠিক HTTPS Video URL দিন।";
        }

        if (
            $error === "" &&
            $videoUrl !== "" &&
            !fs_is_https_url($videoUrl)
        ) {
            $error = "Video URL অবশ্যই HTTPS হতে হবে।";
        }

        if (
            $error === "" &&
            $sourceUrl !== "" &&
            !fs_is_https_url($sourceUrl)
        ) {
            $error = "Source Link অবশ্যই সঠিক HTTPS URL হতে হবে।";
        }

        if ($error === "" && strlen($videoUrl) > 500) {
            $error = "Video URL সর্বোচ্চ 500 characters হতে পারবে।";
        }

        if ($error === "" && strlen($sourceUrl) > 1000) {
            $error = "Source Link সর্বোচ্চ 1000 characters হতে পারবে।";
        }

        if ($error === "") {
            $categoryCheck = $pdo->prepare("
                SELECT id FROM categories WHERE id = ? LIMIT 1
            ");
            $categoryCheck->execute([$category_id]);

            if (!$categoryCheck->fetch(PDO::FETCH_ASSOC)) {
                $error = "নির্বাচিত Category পাওয়া যায়নি।";
            }
        }

        if ($error === "") {
            $slug = create_slug($title);

            if ($slug === "") {
                $slug = "news-" . date("YmdHis");
            }

            $baseSlug = $slug;
            $counter = 1;

            $slugCheck = $pdo->prepare("
                SELECT id FROM news WHERE slug = ? LIMIT 1
            ");

            while (true) {
                $slugCheck->execute([$slug]);

                if (!$slugCheck->fetch(PDO::FETCH_ASSOC)) {
                    break;
                }

                $counter++;
                $slug = $baseSlug . "-" . $counter;
            }

            $publishedAt = $status === "published"
                ? date("Y-m-d H:i:s")
                : null;

            try {
                $insert = $pdo->prepare("
                    INSERT INTO news (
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
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        0, ?, ?, ?
                    )
                ");

                $insert->execute([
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

                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
                $csrfToken = $_SESSION["csrf_token"];
            } catch (PDOException $exception) {
                error_log("Add news error: " . $exception->getMessage());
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
        body { margin:0; background:#f3f4f6; }
        .admin-page { min-height:100vh; padding-bottom:45px; }
        .admin-header { background:#111827; color:#fff; padding:18px 0; }
        .admin-header-inner {
            display:flex; justify-content:space-between; align-items:center;
            gap:15px; flex-wrap:wrap;
        }
        .admin-logo { font-size:23px; font-weight:800; }
        .admin-user { display:flex; gap:15px; flex-wrap:wrap; align-items:center; }
        .admin-user a { color:#fff; text-decoration:none; }
        .admin-user a:hover { color:#fbbf24; }
        .admin-content { padding:30px 0; }
        .admin-title { margin-bottom:22px; }
        .admin-title h1 { margin:0 0 7px; font-size:28px; }
        .admin-title p { margin:0; color:#64748b; }
        .news-form-box {
            background:#fff; border:1px solid #e5e7eb; border-radius:12px;
            padding:28px; box-shadow:0 8px 25px rgba(0,0,0,.04);
        }
        .section-title {
            margin:8px 0 18px; padding-bottom:10px;
            border-bottom:1px solid #e5e7eb; font-size:19px;
        }
        .form-row {
            display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px;
        }
        .form-group { margin-bottom:19px; min-width:0; }
        .form-group label { display:block; margin-bottom:7px; font-weight:700; }
        .form-group input, .form-group select, .form-group textarea {
            box-sizing:border-box; width:100%; padding:12px;
            border:1px solid #cbd5e1; border-radius:7px; font:inherit;
        }
        .form-group textarea { min-height:280px; resize:vertical; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline:0; border-color:#b30000;
        }
        .help { display:block; margin-top:6px; color:#64748b; font-size:13px; }
        .alert { padding:13px 16px; border-radius:7px; margin-bottom:18px; }
        .alert-error { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; }
        .alert-success { background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; }
        .type-options { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; }
        .type-option {
            display:flex; align-items:center; gap:9px; padding:13px;
            border:1px solid #dbe2ea; border-radius:8px; background:#f8fafc;
        }
        .type-option input { width:auto; }
        .special-box {
            display:flex; gap:10px; padding:15px; border-radius:8px;
            border:1px solid #f4d28a; background:#fffbeb;
        }
        .special-box input { width:auto; margin-top:4px; }
        .special-box strong { color:#92400e; }
        .special-box small { display:block; color:#92400e; margin-top:4px; }
        .image-info {
            margin-top:9px; padding:11px; border-left:3px solid #b30000;
            background:#f8fafc; color:#475569; font-size:13px; line-height:1.6;
        }
        .blob-upload-status { margin-top:9px; font-size:13px; font-weight:700; }
        .upload-processing { color:#92400e; }
        .upload-success { color:#166534; }
        .upload-error { color:#991b1b; }
        .blob-upload-progress { width:100%; height:8px; margin-top:8px; }
        .image-preview {
            display:block; max-width:340px; max-height:230px; margin-top:13px;
            border:1px solid #ddd; border-radius:8px; object-fit:cover;
        }
        .hidden { display:none !important; }
        .actions { display:flex; gap:10px; flex-wrap:wrap; margin-top:8px; }
        .btn {
            display:inline-flex; justify-content:center; align-items:center;
            padding:12px 20px; border:0; border-radius:7px;
            text-decoration:none; font-weight:700; cursor:pointer; font:inherit;
        }
        .btn-primary { background:#b30000; color:#fff; }
        .btn-secondary { background:#1f2937; color:#fff; }
        .btn:disabled { opacity:.65; cursor:not-allowed; }
        @media(max-width:700px) {
            .admin-header-inner { flex-direction:column; text-align:center; }
            .admin-user { justify-content:center; }
            .form-row, .type-options { grid-template-columns:1fr; gap:0; }
            .type-options { gap:9px; }
            .news-form-box { padding:18px; }
            .actions { flex-direction:column; }
            .actions .btn { width:100%; box-sizing:border-box; }
        }
    </style>
</head>
<body>
<div class="admin-page">
    <header class="admin-header">
        <div class="container admin-header-inner">
            <div class="admin-logo"><?php echo e(SITE_NAME); ?> — Admin</div>
            <nav class="admin-user">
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
                <div class="alert alert-error"><?php echo e($error); ?></div>
            <?php endif; ?>

            <?php if ($success !== ""): ?>
                <div class="alert alert-success"><?php echo e($success); ?></div>
            <?php endif; ?>

            <div class="news-form-box">
                <form method="POST" action="" enctype="multipart/form-data" id="add-news-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

                    <h2 class="section-title">সংবাদের মূল তথ্য</h2>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="title">সংবাদের Title *</label>
                            <input type="text" id="title" name="title"
                                   value="<?php echo e($title); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="category_id">Category *</label>
                            <select id="category_id" name="category_id" required>
                                <option value="">-- Category নির্বাচন করুন --</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo (int)$category["id"]; ?>"
                                        <?php echo $category_id === (int)$category["id"] ? "selected" : ""; ?>>
                                        <?php echo e($category["name"]); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="headline">Headline</label>
                        <input type="text" id="headline" name="headline"
                               value="<?php echo e($headline); ?>"
                               placeholder="সংবাদের সংক্ষিপ্ত Headline">
                    </div>

                    <h2 class="section-title">News Type</h2>

                    <div class="form-group">
                        <div class="type-options">
                            <label class="type-option">
                                <input type="radio" name="news_type" value="standard"
                                    <?php echo $newsType === "standard" ? "checked" : ""; ?>>
                                সাধারণ সংবাদ
                            </label>
                            <label class="type-option">
                                <input type="radio" name="news_type" value="video"
                                    <?php echo $newsType === "video" ? "checked" : ""; ?>>
                                Video News
                            </label>
                            <label class="type-option">
                                <input type="radio" name="news_type" value="photo"
                                    <?php echo $newsType === "photo" ? "checked" : ""; ?>>
                                Photo News
                            </label>
                        </div>
                        <span class="help">Video News-এর জন্য Video URL এবং Photo News-এর জন্য ছবি প্রয়োজন।</span>
                    </div>

                    <div class="form-group">
                        <label class="special-box">
                            <input type="checkbox" name="is_special" value="1"
                                <?php echo $isSpecial ? "checked" : ""; ?>>
                            <span>
                                <strong>Special News হিসেবে দেখান</strong>
                                <small>এই সংবাদটি ওয়েবসাইটের Special News অংশে দেখানোর জন্য চিহ্নিত করুন।</small>
                            </span>
                        </label>
                    </div>

                    <h2 class="section-title">ছবি ও ভিডিও</h2>

                    <div class="form-group">
                        <label for="image">সংবাদের ছবি</label>
                        <input type="file" id="image" name="image"
                               accept="image/jpeg,image/png,image/webp"
                               data-blob-upload data-preview="#news-image-preview">
                        <input type="hidden" id="image_url" name="image_url"
                               value="<?php echo e($imageUrl); ?>">

                        <div class="image-info">
                            JPG, PNG অথবা WebP ছবি। সর্বোচ্চ 40MB। ছবি Vercel Blob-এ Upload হবে।
                        </div>

                        <div id="blob-upload-status" class="blob-upload-status" aria-live="polite"></div>
                        <progress id="blob-upload-progress" class="blob-upload-progress hidden"
                                  max="100" value="0"></progress>

                        <img id="news-image-preview"
                             class="image-preview <?php echo $imageUrl === "" ? "hidden" : ""; ?>"
                             src="<?php echo e($imageUrl); ?>" alt="Image preview">
                    </div>

                    <div class="form-group">
                        <label for="video_url">Video URL</label>
                        <input type="url" id="video_url" name="video_url"
                               value="<?php echo e($videoUrl); ?>"
                               placeholder="https://...">
                        <span class="help">YouTube বা অন্য HTTPS Video URL দিন। Video News হলে এটি বাধ্যতামূলক।</span>
                    </div>

                    <h2 class="section-title">সংবাদের Content ও Source</h2>

                    <div class="form-group">
                        <label for="content">সংবাদের Content *</label>
                        <textarea id="content" name="content" required><?php echo e($content); ?></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="reporter">Reporter</label>
                            <input type="text" id="reporter" name="reporter"
                                   value="<?php echo e($reporter); ?>"
                                   placeholder="সাংবাদিকের নাম">
                        </div>

                        <div class="form-group">
                            <label for="source_url">Original Source Link</label>
                            <input type="url" id="source_url" name="source_url"
                                   value="<?php echo e($sourceUrl); ?>"
                                   placeholder="https://original-source.com/news">
                            <span class="help">সংবাদের মূল সূত্রের HTTPS Link দিন।</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="draft" <?php echo $status === "draft" ? "selected" : ""; ?>>Draft</option>
                            <option value="published" <?php echo $status === "published" ? "selected" : ""; ?>>Published</option>
                        </select>
                    </div>

                    <div class="actions">
                        <button type="submit" id="save-news-button" class="btn btn-primary">
                            সংবাদ Save করুন
                        </button>
                        <a href="<?php echo e(SITE_URL); ?>/admin/news-list.php"
                           class="btn btn-secondary">News List</a>
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>

<script src="<?php echo e(SITE_URL); ?>/app.js" defer></script>
</body>
</html>
