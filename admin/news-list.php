
<?php

session_start();

require_once dirname(__DIR__) . "/config/config.php";
require_once dirname(__DIR__) . "/config/database.php";
require_once dirname(__DIR__) . "/includes/functions.php";

// =====================================================
// AUTHENTICATION
// =====================================================

if (!isset($_SESSION["admin_id"])) {
    header("Location: " . SITE_URL . "/admin/login.php");
    exit;
}

// =====================================================
// HELPER FUNCTIONS
// =====================================================

if (!function_exists("news_list_escape")) {
    function news_list_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ""),
            ENT_QUOTES,
            "UTF-8"
        );
    }
}

function news_list_image_url($image): string
{
    $image = trim((string)$image);

    if ($image === "") {
        return "";
    }

    if (preg_match("~^https?://~i", $image)) {
        return $image;
    }

    if (strpos($image, "/") === 0) {
        return $image;
    }

    return SITE_URL . "/uploads/" . rawurlencode(basename($image));
}

function news_list_type_label($type): string
{
    switch ($type) {
        case "video":
            return "ভিডিও নিউজ";

        case "photo":
            return "ফটো নিউজ";

        default:
            return "সাধারণ সংবাদ";
    }
}

// =====================================================
// CSRF
// =====================================================

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

// =====================================================
// DELETE NEWS
// Existing admin functionality
// =====================================================

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["delete_news"])
) {
    $postedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $postedToken)) {
        http_response_code(403);
        exit("Invalid CSRF token.");
    }

    $deleteId = filter_input(
        INPUT_POST,
        "delete_id",
        FILTER_VALIDATE_INT
    );

    if ($deleteId && $deleteId > 0) {

        $imageStmt = $pdo->prepare("
            SELECT image
            FROM news
            WHERE id = ?
            LIMIT 1
        ");

        $imageStmt->execute([$deleteId]);
        $newsToDelete = $imageStmt->fetch(PDO::FETCH_ASSOC);

        $deleteStmt = $pdo->prepare("
            DELETE FROM news
            WHERE id = ?
        ");

        $deleteStmt->execute([$deleteId]);

        // Only remove an existing local upload.
        // Never attempt to delete a Vercel Blob URL.

        if (
            $newsToDelete
            && !empty($newsToDelete["image"])
            && !preg_match(
                "~^https?://~i",
                $newsToDelete["image"]
            )
        ) {
            $localImage = basename($newsToDelete["image"]);

            $imagePath = dirname(__DIR__)
                . "/uploads/"
                . $localImage;

            if (is_file($imagePath)) {
                unlink($imagePath);
            }
        }
    }

    header(
        "Location: " . SITE_URL . "/admin/news-list.php?deleted=1"
    );
    exit;
}

// =====================================================
// FILTERS
// =====================================================

$search = trim($_GET["search"] ?? "");

$categoryId = filter_var(
    $_GET["category"] ?? "",
    FILTER_VALIDATE_INT
);

$status = $_GET["status"] ?? "";
$newsType = $_GET["news_type"] ?? "";
$specialFilter = $_GET["special"] ?? "";

$allowedStatuses = ["published", "draft"];
$allowedTypes = ["standard", "video", "photo"];

if (!in_array($status, $allowedStatuses, true)) {
    $status = "";
}

if (!in_array($newsType, $allowedTypes, true)) {
    $newsType = "";
}

if (!in_array($specialFilter, ["1", "0"], true)) {
    $specialFilter = "";
}

// =====================================================
// CATEGORIES
// =====================================================

$categoryStmt = $pdo->query("
    SELECT id, name
    FROM categories
    ORDER BY id ASC
");

$categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// NEWS QUERY
// =====================================================

$sql = "
    SELECT
        news.*,
        categories.name AS category_name
    FROM news
    LEFT JOIN categories
        ON news.category_id = categories.id
    WHERE 1=1
";

$params = [];

// Search

if ($search !== "") {
    $sql .= "
        AND (
            news.title LIKE ?
            OR news.headline LIKE ?
            OR news.reporter LIKE ?
        )
    ";

    $keyword = "%" . $search . "%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

// Category

if ($categoryId && $categoryId > 0) {
    $sql .= " AND news.category_id = ?";
    $params[] = $categoryId;
}

// Status

if ($status !== "") {
    $sql .= " AND news.status = ?";
    $params[] = $status;
}

// News Type

if ($newsType !== "") {
    $sql .= " AND news.news_type = ?";
    $params[] = $newsType;
}

// Special News

if ($specialFilter !== "") {
    $sql .= " AND news.is_special = ?";
    $params[] = (int)$specialFilter;
}

// Order

$sql .= "
    ORDER BY
        news.created_at DESC,
        news.id DESC
    LIMIT 100
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$newsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// STATISTICS
// =====================================================

$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total_news,
        SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published_news,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_news,
        SUM(CASE WHEN is_special = 1 THEN 1 ELSE 0 END) AS special_news,
        COALESCE(SUM(view_count), 0) AS total_views
    FROM news
");

$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="bn">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        সংবাদ তালিকা | <?php echo news_list_escape(SITE_NAME); ?>
    </title>

    <link
        rel="stylesheet"
        href="<?php echo news_list_escape(SITE_URL); ?>/assets/style.css"
    >

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f3f5f9;
            color: #172033;
            font-family: Arial, sans-serif;
        }

        .admin-page {
            max-width: 1450px;
            margin: 30px auto 60px;
            padding: 0 18px;
        }

        .admin-header {
            background: #111827;
            color: #fff;
            padding: 22px 25px;
            border-radius: 12px;
            margin-bottom: 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .admin-header h1 {
            margin: 0;
            font-size: 25px;
        }

        .admin-header-actions {
            display: flex;
            gap: 9px;
            flex-wrap: wrap;
        }

        .admin-btn {
            display: inline-block;
            text-decoration: none;
            padding: 10px 15px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
        }

        .btn-home {
            background: #fff;
            color: #111827;
        }

        .btn-add {
            background: #d49b31;
            color: #111827;
        }

        .btn-logout {
            background: #374151;
            color: #fff;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 15px;
            margin-bottom: 22px;
        }

        .stat-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 19px;
            min-width: 0;
        }

        .stat-card small {
            display: block;
            color: #6b7280;
            margin-bottom: 10px;
            font-size: 13px;
        }

        .stat-card strong {
            font-size: 25px;
            color: #111827;
        }

        .filter-box {
            background: #fff;
            border: 1px solid #e5e7eb;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .filter-form {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr 1fr auto;
            gap: 12px;
            align-items: end;
        }

        .filter-group label {
            display: block;
            margin-bottom: 7px;
            font-size: 13px;
            font-weight: 700;
            color: #4b5563;
        }

        .filter-input,
        .filter-select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            background: #fff;
            font-size: 13px;
            min-width: 0;
        }

        .filter-button {
            padding: 11px 18px;
            border: 0;
            border-radius: 6px;
            background: #172033;
            color: #fff;
            font-weight: 700;
            cursor: pointer;
        }

        .reset-link {
            display: inline-block;
            margin-top: 7px;
            color: #555;
            font-size: 12px;
        }

        .success-message {
            background: #e8f7e8;
            color: #176b17;
            border: 1px solid #a9dca9;
            padding: 13px 16px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .news-table-box {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1250px;
        }

        th {
            background: #111827;
            color: #fff;
            padding: 14px 11px;
            text-align: left;
            font-size: 12px;
            white-space: nowrap;
        }

        td {
            padding: 13px 11px;
            border-bottom: 1px solid #edf0f4;
            vertical-align: middle;
            font-size: 13px;
        }

        tr:hover td {
            background: #fafbfc;
        }

        .news-thumb {
            width: 75px;
            height: 55px;
            object-fit: cover;
            border-radius: 5px;
            display: block;
            background: #eee;
        }

        .no-thumb {
            width: 75px;
            height: 55px;
            border-radius: 5px;
            background: #edf0f4;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #888;
            font-size: 11px;
        }

        .news-title {
            font-weight: 700;
            color: #172033;
            line-height: 1.5;
            max-width: 300px;
        }

        .news-headline {
            color: #777;
            font-size: 11px;
            margin-top: 5px;
            max-width: 300px;
            line-height: 1.5;
        }

        .status,
        .type-badge,
        .special-badge {
            display: inline-block;
            padding: 5px 8px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-published {
            background: #dcfce7;
            color: #166534;
        }

        .status-draft {
            background: #fef3c7;
            color: #92400e;
        }

        .type-standard {
            background: #e5e7eb;
            color: #374151;
        }

        .type-video {
            background: #fee2e2;
            color: #991b1b;
        }

        .type-photo {
            background: #dbeafe;
            color: #1e40af;
        }

        .special-badge {
            background: #fef3c7;
            color: #92400e;
            margin-top: 5px;
        }

        .view-count {
            font-weight: 700;
            color: #172033;
            white-space: nowrap;
        }

        .action-buttons {
            display: flex;
            gap: 7px;
            align-items: center;
        }

        .edit-btn {
            background: #172033;
            color: #fff;
            padding: 7px 11px;
            border-radius: 5px;
            text-decoration: none;
            font-size: 12px;
        }

        .delete-btn {
            background: #b91c1c;
            color: #fff;
            padding: 7px 10px;
            border: 0;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
        }

        .source-link {
            color: #2563eb;
            text-decoration: none;
            font-size: 12px;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #777;
        }

        .empty-state h2 {
            color: #333;
        }

        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
            }

            .filter-form {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 650px) {
            .admin-page {
                margin-top: 15px;
                padding: 0 10px;
            }

            .admin-header {
                padding: 18px;
            }

            .admin-header h1 {
                font-size: 21px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 9px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-card strong {
                font-size: 21px;
            }

            .filter-form {
                grid-template-columns: 1fr;
            }
        }

    </style>

</head>

<body>

<div class="admin-page">

    <!-- HEADER -->

    <div class="admin-header">

        <h1>সংবাদ তালিকা</h1>

        <div class="admin-header-actions">

            <a
                href="<?php echo news_list_escape(SITE_URL); ?>/index.php"
                class="admin-btn btn-home"
            >
                ওয়েবসাইট
            </a>

            <a
                href="<?php echo news_list_escape(SITE_URL); ?>/admin/add-news.php"
                class="admin-btn btn-add"
            >
                + সংবাদ যোগ করুন
            </a>

            <a
                href="<?php echo news_list_escape(SITE_URL); ?>/admin/logout.php"
                class="admin-btn btn-logout"
            >
                Logout
            </a>

        </div>

    </div>

    <!-- SUCCESS MESSAGE -->

    <?php if (isset($_GET["deleted"])): ?>

        <div class="success-message">
            সংবাদ সফলভাবে মুছে ফেলা হয়েছে।
        </div>

    <?php endif; ?>

    <!-- STATISTICS -->

    <div class="stats-grid">

        <div class="stat-card">
            <small>মোট সংবাদ</small>
            <strong>
                <?php echo number_format((int)$stats["total_news"]); ?>
            </strong>
        </div>

        <div class="stat-card">
            <small>Published</small>
            <strong>
                <?php echo number_format((int)$stats["published_news"]); ?>
            </strong>
        </div>

        <div class="stat-card">
            <small>Draft</small>
            <strong>
                <?php echo number_format((int)$stats["draft_news"]); ?>
            </strong>
        </div>

        <div class="stat-card">
            <small>Special News</small>
            <strong>
                <?php echo number_format((int)$stats["special_news"]); ?>
            </strong>
        </div>

        <div class="stat-card">
            <small>মোট Views</small>
            <strong>
                <?php echo number_format((int)$stats["total_views"]); ?>
            </strong>
        </div>

    </div>

    <!-- FILTERS -->

    <div class="filter-box">

        <form
            method="GET"
            action="<?php echo news_list_escape(SITE_URL); ?>/admin/news-list.php"
            class="filter-form"
        >

            <div class="filter-group">

                <label>সংবাদ খুঁজুন</label>

                <input
                    type="text"
                    name="search"
                    class="filter-input"
                    value="<?php echo news_list_escape($search); ?>"
                    placeholder="শিরোনাম / হেডলাইন / রিপোর্টার"
                >

            </div>

            <div class="filter-group">

                <label>ক্যাটাগরি</label>

                <select name="category" class="filter-select">

                    <option value="">সব ক্যাটাগরি</option>

                    <?php foreach ($categories as $category): ?>

                        <option
                            value="<?php echo (int)$category["id"]; ?>"
                            <?php echo (
                                (string)$categoryId ===
                                (string)$category["id"]
                            ) ? "selected" : ""; ?>
                        >
                            <?php echo news_list_escape($category["name"]); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="filter-group">

                <label>স্ট্যাটাস</label>

                <select name="status" class="filter-select">

                    <option value="">সব</option>

                    <option
                        value="published"
                        <?php echo $status === "published" ? "selected" : ""; ?>
                    >
                        Published
                    </option>

                    <option
                        value="draft"
                        <?php echo $status === "draft" ? "selected" : ""; ?>
                    >
                        Draft
                    </option>

                </select>

            </div>

            <div class="filter-group">

                <label>সংবাদের ধরন</label>

                <select name="news_type" class="filter-select">

                    <option value="">সব ধরন</option>

                    <option
                        value="standard"
                        <?php echo $newsType === "standard" ? "selected" : ""; ?>
                    >
                        সাধারণ সংবাদ
                    </option>

                    <option
                        value="video"
                        <?php echo $newsType === "video" ? "selected" : ""; ?>
                    >
                        ভিডিও নিউজ
                    </option>

                    <option
                        value="photo"
                        <?php echo $newsType === "photo" ? "selected" : ""; ?>
                    >
                        ফটো নিউজ
                    </option>

                </select>

            </div>

            <div class="filter-group">

                <label>Special News</label>

                <select name="special" class="filter-select">

                    <option value="">সব সংবাদ</option>

                    <option
                        value="1"
                        <?php echo $specialFilter === "1" ? "selected" : ""; ?>
                    >
                        শুধু Special
                    </option>

                    <option
                        value="0"
                        <?php echo $specialFilter === "0" ? "selected" : ""; ?>
                    >
                        সাধারণ
                    </option>

                </select>

            </div>

            <div class="filter-group">

                <button type="submit" class="filter-button">
                    Filter
                </button>

                <a
                    href="<?php echo news_list_escape(SITE_URL); ?>/admin/news-list.php"
                    class="reset-link"
                >
                    Reset Filter
                </a>

            </div>

        </form>

    </div>

    <!-- NEWS TABLE -->

    <div class="news-table-box">

        <?php if (!empty($newsList)): ?>

            <table>

                <thead>

                    <tr>
                        <th>ছবি</th>
                        <th>সংবাদ</th>
                        <th>ক্যাটাগরি</th>
                        <th>ধরন</th>
                        <th>Views</th>
                        <th>রিপোর্টার</th>
                        <th>স্ট্যাটাস</th>
                        <th>তারিখ</th>
                        <th>Source</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($newsList as $news): ?>

                        <?php
                            $type = $news["news_type"] ?? "standard";

                            if (!in_array(
                                $type,
                                ["standard", "video", "photo"],
                                true
                            )) {
                                $type = "standard";
                            }

                            $imageUrl = news_list_image_url(
                                $news["image"] ?? ""
                            );
                        ?>

                        <tr>

                            <!-- IMAGE -->

                            <td>

                                <?php if ($imageUrl !== ""): ?>

                                    <img
                                        src="<?php echo news_list_escape($imageUrl); ?>"
                                        alt=""
                                        class="news-thumb"
                                        loading="lazy"
                                    >

                                <?php else: ?>

                                    <div class="no-thumb">
                                        No Image
                                    </div>

                                <?php endif; ?>

                            </td>

                            <!-- NEWS -->

                            <td>

                                <div class="news-title">
                                    <?php echo news_list_escape($news["title"]); ?>
                                </div>

                                <?php if (!empty($news["headline"])): ?>

                                    <div class="news-headline">
                                        <?php
                                        echo news_list_escape(
                                            mb_substr(
                                                $news["headline"],
                                                0,
                                                100
                                            )
                                        );
                                        ?>
                                    </div>

                                <?php endif; ?>

                                <?php if (!empty($news["is_special"])): ?>

                                    <div>
                                        <span class="special-badge">
                                            ★ Special News
                                        </span>
                                    </div>

                                <?php endif; ?>

                                <?php if (
                                    $type === "video"
                                    && !empty($news["video_url"])
                                ): ?>

                                    <div style="margin-top:5px;">
                                        <a
                                            href="<?php echo news_list_escape($news["video_url"]); ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="source-link"
                                        >
                                            ভিডিও দেখুন
                                        </a>
                                    </div>

                                <?php endif; ?>

                            </td>

                            <!-- CATEGORY -->

                            <td>
                                <?php
                                echo news_list_escape(
                                    $news["category_name"] ?? "-"
                                );
                                ?>
                            </td>

                            <!-- NEWS TYPE -->

                            <td>

                                <span class="type-badge type-<?php echo news_list_escape($type); ?>">
                                    <?php echo news_list_escape(
                                        news_list_type_label($type)
                                    ); ?>
                                </span>

                            </td>

                            <!-- VIEWS -->

                            <td>

                                <span class="view-count">
                                    <?php echo number_format(
                                        (int)($news["view_count"] ?? 0)
                                    ); ?>
                                </span>

                            </td>

                            <!-- REPORTER -->

                            <td>
                                <?php
                                echo !empty($news["reporter"])
                                    ? news_list_escape($news["reporter"])
                                    : "-";
                                ?>
                            </td>

                            <!-- STATUS -->

                            <td>

                                <?php if ($news["status"] === "published"): ?>

                                    <span class="status status-published">
                                        Published
                                    </span>

                                <?php else: ?>

                                    <span class="status status-draft">
                                        Draft
                                    </span>

                                <?php endif; ?>

                            </td>

                            <!-- DATE -->

                            <td>

                                <?php
                                $dateValue = !empty($news["published_at"])
                                    ? $news["published_at"]
                                    : $news["created_at"];

                                echo news_list_escape(
                                    date("d M Y", strtotime($dateValue))
                                );
                                ?>

                            </td>

                            <!-- SOURCE -->

                            <td>

                                <?php if (!empty($news["source_url"])): ?>

                                    <a
                                        href="<?php echo news_list_escape($news["source_url"]); ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="source-link"
                                    >
                                        Original Source
                                    </a>

                                <?php else: ?>

                                    -

                                <?php endif; ?>

                            </td>

                            <!-- ACTION -->

                            <td>

                                <div class="action-buttons">

                                    <a
                                        href="<?php echo news_list_escape(SITE_URL); ?>/admin/edit-news.php?id=<?php echo (int)$news["id"]; ?>"
                                        class="edit-btn"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        action="<?php echo news_list_escape(SITE_URL); ?>/admin/news-list.php"
                                        onsubmit="return confirm('আপনি কি নিশ্চিত যে এই সংবাদটি মুছে ফেলতে চান?');"
                                        style="margin:0;"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo news_list_escape($csrfToken); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="delete_id"
                                            value="<?php echo (int)$news["id"]; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="delete_news"
                                            class="delete-btn"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty-state">

                <h2>কোনো সংবাদ পাওয়া যায়নি</h2>

                <p>
                    Search অথবা Filter পরিবর্তন করে আবার চেষ্টা করুন।
                </p>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
