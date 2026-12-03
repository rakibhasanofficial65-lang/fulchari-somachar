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

function edit_is_https_url(string $url): bool
{
    return $url !== ""
        && filter_var($url, FILTER_VALIDATE_URL)
        && strtolower((string)parse_url($url, PHP_URL_SCHEME)) === "https";
}

function edit_is_blob_url(string $url): bool
{
    return (bool)preg_match(
        '#^https://[a-z0-9-]+\.public\.blob\.vercel-storage\.com/.+$#i',
        $url
    );
}

$newsId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$newsId || $newsId <= 0) {
    header("Location: " . SITE_URL . "/admin/news-list.php");
    exit;
}

$newsStmt = $pdo->prepare("
    SELECT *
    FROM news
    WHERE id = ?
    LIMIT 1
");
$newsStmt->execute([$newsId]);
$news = $newsStmt->fetch(PDO::FETCH_ASSOC);

if (!$news) {
    http_response_code(404);
    exit("সংবাদ পাওয়া যায়নি।");
}

$categoryStmt = $pdo->query("
    SELECT id, name
    FROM categories
    ORDER BY id ASC
");
$categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);

$error = "";
$success = "";

$title = (string)($news["title"] ?? "");
$headline = (string)($news["headline"] ?? "");
$category_id = (int)$news["category_id"];
$content = (string)($news["content"] ?? "");
$reporter = (string)($news["reporter"] ?? "");
$status = (string)($news["status"] ?? "draft");

$newsType = (string)($news["news_type"] ?? "standard");
$isSpecial = (int)($news["is_special"] ?? 0);
$videoUrl = (string)($news["video_url"] ?? "");
$sourceUrl = (string)($news["source_url"] ?? "");

$currentImage = (string)($news["image"] ?? "");
$viewCount = (int)($news["view_count"] ?? 0);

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
        $content = trim((string)($_POST["content"] ?? ""));
        $reporter = trim((string)($_POST["reporter"] ?? ""));
        $status = (string)($_POST["status"] ?? "draft");

        $newsType = (string)($_POST["news_type"] ?? "standard");
        $isSpecial = isset($_POST["is_special"]) ? 1 : 0;
        $videoUrl = trim((string)($_POST["video_url"] ?? ""));
        $sourceUrl = trim((string)($_POST["source_url"] ?? ""));

        // নতুন Upload করা ছবির URL
        $newImageUrl = trim((string)($_POST["image_url"] ?? ""));

        // পুরোনো ছবি Remove করার নির্দেশ
        $removeImage = isset($_POST["remove_image"]);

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

        if (
            $error === "" &&
            $newImageUrl !== "" &&
            !edit_is_blob_url($newImageUrl)
        ) {
            $error = "নতুন ছবির URL সঠিক নয়। Vercel Blob থেকে Upload করুন।";
        }

        if (
            $error === "" &&
            $videoUrl !== "" &&
            !edit_is_https_url($videoUrl)
        ) {
            $error = "Video URL অবশ্যই সঠিক HTTPS URL হতে হবে।";
        }

        if (
            $error === "" &&
            $newsType === "video" &&
            !edit_is_https_url($videoUrl)
        ) {
            $error = "Video News-এর জন্য সঠিক HTTPS Video URL দিন।";
        }

        if (
            $error === "" &&
            $sourceUrl !== "" &&
            !edit_is_https_url($sourceUrl)
        ) {
            $error = "Source Link অবশ্যই সঠিক HTTPS URL হতে হবে।";
        }

        if ($error === "" && strlen($videoUrl) > 500) {
            $error = "Video URL সর্বোচ্চ 500 characters হতে পারবে।";
        }

        if ($error === "" && strlen($sourceUrl) > 1000) {
            $error = "Source Link সর্বোচ্চ 1000 characters হতে পারবে।";
        }

        // নতুন ছবি, Remove নির্দেশ বা আগের ছবি — কোনটি থাকবে?
        $imageToSave = $currentImage;

        if ($removeImage) {
            $imageToSave = "";
        }

        if ($newImageUrl !== "") {
            $imageToSave = $newImageUrl;
        }

        if (
            $error === "" &&
            $newsType === "photo" &&
            $imageToSave === ""
        ) {
            $error = "Photo News-এর জন্য একটি ছবি প্রয়োজন।";
        }

        // Category যাচাই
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

        // Slug তৈরি এবং duplicate যাচাই
        if ($error === "") {
            $slug = create_slug($title);

            if ($slug === "") {
                $slug = "news-" . date("YmdHis");
            }

            $baseSlug = $slug;
            $counter = 1;

            $slugCheck = $pdo->prepare("
                SELECT id
                FROM news
                WHERE slug = ?
                  AND id != ?
                LIMIT 1
            ");

            while (true) {
                $slugCheck->execute([$slug, $newsId]);

                if (!$slugCheck->fetch(PDO::FETCH_ASSOC)) {
                    break;
                }

                $counter++;
                $slug = $baseSlug . "-" . $counter;
            }
        }

        // Published date ঠিক রাখা
        if ($status === "published") {
            if (!empty($news["published_at"])) {
                $publishedAt = $news["published_at"];
            } else {
                $publishedAt = date("Y-m-d H:i:s");
            }
        } else {
            $publishedAt = null;
        }

        if ($error === "") {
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
                    LIMIT 1
                ");

                $updateStmt->execute([
                    $headline !== "" ? $headline : null,
                    $title,
                    $slug,
                    $category_id,
                    $imageToSave !== "" ? $imageToSave : null,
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

                // View Count অপরিবর্তিত থাকবে।
                $success = "সংবাদ সফলভাবে Update হয়েছে।";

                // Updated data পুনরায় Load
                $newsStmt = $pdo->prepare("
                    SELECT *
                    FROM news
                    WHERE id = ?
                    LIMIT 1
                ");
                $newsStmt->execute([$newsId]);
                $news = $newsStmt->fetch(PDO::FETCH_ASSOC);

                $currentImage = (string)($news["image"] ?? "");
                $viewCount = (int)($news["view_count"] ?? 0);

                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
                $csrfToken = $_SESSION["csrf_token"];

            } catch (PDOException $exception) {
                error_log("Edit news error: " . $exception->getMessage());
                $error = "সংবাদ Update করা যায়নি। Database Error হয়েছে।";
            }
        }
    }
}

// বর্তমান ছবির Display URL
$currentImageUrl = "";

if ($currentImage !== "") {
    $currentImageUrl = function_exists("image_url")
        ? image_url($currentImage)
        : $currentImage;
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>সংবাদ Edit - <?php echo e(SITE_NAME); ?></title>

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
        .current-image-box {
            margin-top:12px; padding:14px; border:1px solid #e5e7eb;
            border-radius:8px; background:#f8fafc;
        }
        .current-image {
            display:block; max-width:340px; max-height:230px;
            margin:12px 0; border-radius:8px; object-fit:cover;
        }
        .remove-image {
            display:flex !important; align-items:center; gap:9px;
            color:#b91c1c; font-weight:600;
        }
        .remove-image input { width:auto; }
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
        .view-count-box {
            padding:14px; margin-bottom:20px; border:1px solid #dbeafe;
            border-radius:8px; background:#eff6ff; color:#1e40af;
        }
        .view-count-box strong { font-size:20px; }
        .actions { display:flex; gap:10px; flex-wrap:wrap; margin-top:8px; }
        .btn {
            display:inline-flex; justify-content:center; align-items:center;
            padding:12px 20px; border:0; border-radius:7px;
            text-decoration:none; font-weight:700; cursor:pointer; font:inherit;
        }
        .btn-primary { background:#b30000; color:#fff; }
        .btn-secondary { background:#1f2937; color:#fff; }
        .btn-view { background:#166534; color:#fff; }
        @media(max-width:700px) {
            .admin-header-inner { flex-direction:column; text-align:center; }
            .admin-user { justify-content:center; }
            .form-row, .type-options { grid-template-columns:1fr; gap:0; }
            .type-options { gap:9px; }
            .news-form-box { padding:18px; }
            .current-image, .image-preview { max-width:100%; height:auto; }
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
                <a href="<?php echo e(SITE_URL); ?>/admin/news-list.php">News List</a>
                <a href="<?php echo e(SITE_URL); ?>/admin/logout.php">Logout</a>
            </nav>
        </div>
    </header>

    <main class="admin-content">
        <div class="container">
            <div class="admin-title">
                <h1>সংবাদ Edit করুন</h1>
                <p>সংবাদের তথ্য, ছবি, ভিডিও, Source Link এবং Special News সেটিংস পরিবর্তন করুন।</p>
            </div>

            <div class="view-count-box">
                মোট পাঠক দেখেছেন:
                <strong><?php echo number_format($viewCount); ?></strong>
                বার
            </div>

            <?php if ($error !== ""): ?>
                <div class="alert alert-error"><?php echo e($error); ?></div>
            <?php endif; ?>

            <?php if ($success !== ""): ?>
                <div class="alert alert-success"><?php echo e($success); ?></div>
            <?php endif; ?>

            <div class="news-form-box">
                <form method="POST" action="<?php echo e(SITE_URL); ?>/admin/edit-news.php?id=<?php echo (int)$newsId; ?>"
                      enctype="multipart/form-data" id="add-news-form">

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
                               value="<?php echo e($headline); ?>">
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
                    </div>

                    <div class="form-group">
                        <label class="special-box">
                            <input type="checkbox" name="is_special" value="1"
                                <?php echo $isSpecial ? "checked" : ""; ?>>
                            <span>
                                <strong>Special News হিসেবে দেখান</strong>
                                <small>এই সংবাদটি Special News অংশে দেখানোর জন্য চিহ্নিত করুন।</small>
                            </span>
                        </label>
                    </div>

                    <h2 class="section-title">ছবি ও ভিডিও</h2>

                    <?php if ($currentImageUrl !== ""): ?>
                        <div class="current-image-box">
                            <strong>বর্তমান ছবি:</strong>
                            <img src="<?php echo e($currentImageUrl); ?>"
                                 class="current-image" alt="Current news image">

                            <label class="remove-image">
                                <input type="checkbox" name="remove_image" value="1">
                                বর্তমান ছবি Remove করুন
                            </label>
                        </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="image">নতুন ছবি Upload করুন</label>
                        <input type="file" id="image" name="image"
                               accept="image/jpeg,image/png,image/webp"
                               data-blob-upload data-preview="#news-image-preview">

                        <input type="hidden" id="image_url" name="image_url" value="">

                        <div class="image-info">
                            JPG, PNG অথবা WebP। সর্বোচ্চ 40MB। নতুন ছবি Upload করলে বর্তমান ছবির জায়গায় নতুন ছবি বসবে।
                            নতুন ছবি না দিলে বর্তমান ছবি অপরিবর্তিত থাকবে।
                        </div>

                        <div id="blob-upload-status" class="blob-upload-status" aria-live="polite"></div>
                        <progress id="blob-upload-progress" class="blob-upload-progress hidden"
                                  max="100" value="0"></progress>

                        <img id="news-image-preview" class="image-preview hidden"
                             src="" alt="New image preview">
                    </div>

                    <div class="form-group">
                        <label for="video_url">Video URL</label>
                        <input type="url" id="video_url" name="video_url"
                               value="<?php echo e($videoUrl); ?>"
                               placeholder="https://...">
                    </div>

                    <h2 class="section-title">Content ও Source</h2>

                    <div class="form-group">
                        <label for="content">সংবাদের Content *</label>
                        <textarea id="content" name="content" required><?php echo e($content); ?></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="reporter">Reporter</label>
                            <input type="text" id="reporter" name="reporter"
                                   value="<?php echo e($reporter); ?>">
                        </div>

                        <div class="form-group">
                            <label for="source_url">Original Source Link</label>
                            <input type="url" id="source_url" name="source_url"
                                   value="<?php echo e($sourceUrl); ?>"
                                   placeholder="https://original-source.com/news">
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
                            Update করুন
                        </button>

                        <a href="<?php echo e(SITE_URL); ?>/admin/news-list.php"
                           class="btn btn-secondary">News List</a>

                        <?php if (!empty($news["slug"])): ?>
                            <a href="<?php echo e(SITE_URL); ?>/news/<?php echo rawurlencode((string)$news["slug"]); ?>"
                               target="_blank" rel="noopener" class="btn btn-view">
                                সংবাদ দেখুন
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>

<script src="<?php echo e(SITE_URL); ?>/app.js" defer></script>
</body>
</html>
