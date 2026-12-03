<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . "/config/config.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/functions.php";

date_default_timezone_set("Asia/Dhaka");


// =====================================================
// HELPERS
// =====================================================

function article_e($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}


function article_image_url($image): string
{
    $image = trim((string)$image);

    if ($image === "") {
        return "";
    }

    // Vercel Blob and other absolute HTTPS image URLs.
    if (preg_match('#^https?://#i', $image)) {
        return $image;
    }

    // Relative legacy uploads.
    return image_url($image);
}


function article_video_embed_url(string $url): string
{
    $url = trim($url);

    if ($url === "") {
        return "";
    }

    $parts = parse_url($url);

    if (!$parts || empty($parts["host"])) {
        return "";
    }

    $host = strtolower($parts["host"]);
    $path = $parts["path"] ?? "";
    $query = [];

    parse_str($parts["query"] ?? "", $query);

    // YouTube standard URL.
    if (
        $host === "youtube.com" ||
        $host === "www.youtube.com" ||
        $host === "m.youtube.com"
    ) {
        if (($query["v"] ?? "") !== "") {
            return "https://www.youtube-nocookie.com/embed/" .
                rawurlencode($query["v"]);
        }

        if (preg_match('#^/embed/([a-zA-Z0-9_-]+)#', $path, $match)) {
            return "https://www.youtube-nocookie.com/embed/" .
                rawurlencode($match[1]);
        }

        if (preg_match('#^/shorts/([a-zA-Z0-9_-]+)#', $path, $match)) {
            return "https://www.youtube-nocookie.com/embed/" .
                rawurlencode($match[1]);
        }
    }

    // Short YouTube URL.
    if ($host === "youtu.be") {
        $videoId = trim($path, "/");

        if ($videoId !== "") {
            return "https://www.youtube-nocookie.com/embed/" .
                rawurlencode($videoId);
        }
    }

    // Vimeo URL.
    if (
        $host === "vimeo.com" ||
        $host === "www.vimeo.com"
    ) {
        if (preg_match('#/([0-9]+)$#', $path, $match)) {
            return "https://player.vimeo.com/video/" .
                $match[1];
        }
    }

    return "";
}


// =====================================================
// GET ARTICLE
// =====================================================

$slug = trim((string)($_GET["slug"] ?? ""));

if ($slug === "") {
    http_response_code(404);
    $news = null;
} else {
    $news = get_news_by_slug($pdo, $slug);
}

if (!$news) {
    http_response_code(404);

    $pageTitle = "সংবাদ পাওয়া যায়নি — " . SITE_NAME;
    $pageDescription = "আপনার খোঁজা সংবাদটি পাওয়া যায়নি।";
    $canonicalUrl = site_url("/");
    $ogImage = site_url("assets/logo.png");

    require_once __DIR__ . "/includes/header.php";
    ?>

    <main class="main-content">
        <div class="container">
            <section class="article-not-found">
                <h1>দুঃখিত! সংবাদটি পাওয়া যায়নি</h1>
                <p>সংবাদটি সরানো হয়েছে অথবা লিংকটি সঠিক নয়।</p>
                <a href="<?php echo article_e(site_url("/")); ?>">
                    হোমপেজে ফিরে যান
                </a>
            </section>
        </div>
    </main>

    <style>
        .article-not-found {
            max-width: 700px;
            margin: 70px auto;
            padding: 45px 20px;
            text-align: center;
            background: #fff;
            border: 1px solid #e5e5e5;
            border-radius: 10px;
        }

        .article-not-found h1 {
            font-size: 27px;
            margin-bottom: 12px;
        }

        .article-not-found p {
            color: #666;
            margin-bottom: 25px;
        }

        .article-not-found a {
            display: inline-block;
            padding: 12px 22px;
            background: #b30000;
            color: #fff;
            border-radius: 5px;
            text-decoration: none;
        }
    </style>

    <?php
    require_once __DIR__ . "/includes/footer.php";
    exit;
}


// =====================================================
// INCREMENT VIEW COUNT
// One count per news item per visitor session.
// =====================================================

$newsId = (int)$news["id"];

if (empty($_SESSION["viewed_news"])) {
    $_SESSION["viewed_news"] = [];
}

if (empty($_SESSION["viewed_news"][$newsId])) {

    try {
        $viewStmt = $pdo->prepare("
            UPDATE news
            SET view_count = view_count + 1
            WHERE id = ?
              AND status = 'published'
            LIMIT 1
        ");

        $viewStmt->execute([$newsId]);

        $_SESSION["viewed_news"][$newsId] = true;

        $news["view_count"] = (int)($news["view_count"] ?? 0) + 1;

    } catch (PDOException $exception) {

        error_log(
            "News view count error: " .
            $exception->getMessage()
        );

    }
}


// =====================================================
// ARTICLE DATA
// =====================================================

$title = (string)($news["title"] ?? "");
$headline = (string)($news["headline"] ?? "");
$content = (string)($news["content"] ?? "");
$reporter = (string)($news["reporter"] ?? "");

$image = article_image_url($news["image"] ?? "");

$videoUrl = trim((string)($news["video_url"] ?? ""));
$videoEmbedUrl = article_video_embed_url($videoUrl);

$sourceUrl = trim((string)($news["source_url"] ?? ""));

$categoryName = (string)($news["category_name"] ?? "");
$categorySlug = (string)($news["category_slug"] ?? "");

$publishedAt = (string)($news["published_at"] ?? "");

$viewCount = (int)($news["view_count"] ?? 0);

$newsType = (string)($news["news_type"] ?? "standard");
$isSpecial = (int)($news["is_special"] ?? 0);


// =====================================================
// SEO
// =====================================================

$pageTitle = $title . " — " . SITE_NAME;

$pageDescription = $headline !== ""
    ? mb_substr(strip_tags($headline), 0, 160, "UTF-8")
    : mb_substr(strip_tags($content), 0, 160, "UTF-8");

$canonicalUrl = news_url($news["slug"]);

$ogImage = $image !== ""
    ? $image
    : site_url("assets/logo.png");


// =====================================================
// RELATED NEWS
// =====================================================

$relatedNews = [];

try {
    $relatedNews = get_related_news(
        $pdo,
        (int)($news["category_id"] ?? 0),
        $newsId
    );
} catch (Throwable $exception) {
    error_log(
        "Related news error: " .
        $exception->getMessage()
    );
}


// =====================================================
// HEADER
// =====================================================

require_once __DIR__ . "/includes/header.php";

?>

<main class="main-content">

    <div class="container">

        <div class="article-layout">

            <article class="news-article">

                <!-- ARTICLE HEADER -->

                <header class="article-header">

                    <div class="article-labels">

                        <?php if ($categoryName !== ""): ?>

                            <a
                                class="article-category"
                                href="<?php echo article_e(category_url($categorySlug)); ?>"
                            >
                                <?php echo article_e($categoryName); ?>
                            </a>

                        <?php endif; ?>

                        <?php if ($isSpecial): ?>
                            <span class="article-special-label">
                                বিশেষ সংবাদ
                            </span>
                        <?php endif; ?>

                        <?php if ($newsType === "video"): ?>
                            <span class="article-video-label">
                                ভিডিও সংবাদ
                            </span>
                        <?php elseif ($newsType === "photo"): ?>
                            <span class="article-photo-label">
                                ছবি সংবাদ
                            </span>
                        <?php endif; ?>

                    </div>


                    <h1 class="article-title">
                        <?php echo article_e($title); ?>
                    </h1>


                    <?php if ($headline !== ""): ?>

                        <p class="article-headline">
                            <?php echo article_e($headline); ?>
                        </p>

                    <?php endif; ?>


                    <div class="article-meta">

                        <?php if ($reporter !== ""): ?>

                            <span>
                                রিপোর্ট: <?php echo article_e($reporter); ?>
                            </span>

                        <?php else: ?>

                            <span><?php echo article_e(SITE_NAME); ?></span>

                        <?php endif; ?>


                        <?php if ($publishedAt !== ""): ?>

                            <span>
                                <?php echo article_e(format_date_bn($publishedAt)); ?>
                            </span>

                        <?php endif; ?>


                        <span>
                            <span aria-hidden="true">◉</span>
                            <?php echo number_format($viewCount); ?> বার পড়া হয়েছে
                        </span>

                    </div>

                </header>


                <!-- VIDEO -->

                <?php if ($newsType === "video" && $videoEmbedUrl !== ""): ?>

                    <div class="article-video-wrapper">

                        <iframe
                            src="<?php echo article_e($videoEmbedUrl); ?>"
                            title="<?php echo article_e($title); ?>"
                            loading="lazy"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                            allowfullscreen
                            referrerpolicy="strict-origin-when-cross-origin"
                        ></iframe>

                    </div>

                <?php elseif (
                    $newsType === "video" &&
                    $videoUrl !== "" &&
                    preg_match('/\.mp4($|\?)/i', $videoUrl)
                ): ?>

                    <div class="article-video-wrapper">

                        <video controls preload="metadata">
                            <source
                                src="<?php echo article_e($videoUrl); ?>"
                                type="video/mp4"
                            >
                            আপনার ব্রাউজার ভিডিও চালাতে পারছে না।
                        </video>

                    </div>

                <?php endif; ?>


                <!-- FEATURED IMAGE -->

                <?php if ($image !== ""): ?>

                    <figure class="article-featured-image">

                        <img
                            src="<?php echo article_e($image); ?>"
                            alt="<?php echo article_e($title); ?>"
                            loading="eager"
                            fetchpriority="high"
                            decoding="async"
                            onerror="this.closest('figure').style.display='none';"
                        >

                        <figcaption>
                            <?php echo article_e($title); ?>
                        </figcaption>

                    </figure>

                <?php endif; ?>


                <!-- ARTICLE CONTENT -->

                <div class="article-content">

                    <?php
                    // Existing article content is stored as formatted HTML.
                    // Continue rendering that saved HTML.
                    echo $content;
                    ?>

                </div>


                <!-- SOURCE LINK -->

                <?php if (
                    $sourceUrl !== "" &&
                    filter_var($sourceUrl, FILTER_VALIDATE_URL) &&
                    strtolower((string)parse_url($sourceUrl, PHP_URL_SCHEME)) === "https"
                ): ?>

                    <div class="article-source">

                        <strong>সংবাদসূত্র:</strong>

                        <a
                            href="<?php echo article_e($sourceUrl); ?>"
                            target="_blank"
                            rel="noopener noreferrer nofollow"
                        >
                            মূল সংবাদটি পড়ুন ↗
                        </a>

                    </div>

                <?php endif; ?>


                <!-- SHARE -->

                <div class="article-share">

                    <strong>সংবাদটি শেয়ার করুন</strong>

                    <div class="article-share-buttons">

                        <a
                            href="https://www.facebook.com/sharer/sharer.php?u=<?php echo rawurlencode($canonicalUrl); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Facebook
                        </a>

                        <a
                            href="https://wa.me/?text=<?php echo rawurlencode($title . " " . $canonicalUrl); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            WhatsApp
                        </a>

                        <button
                            type="button"
                            id="copyArticleLink"
                            data-url="<?php echo article_e($canonicalUrl); ?>"
                        >
                            লিংক কপি
                        </button>

                    </div>

                    <span
                        id="copyArticleMessage"
                        class="copy-article-message"
                        aria-live="polite"
                    ></span>

                </div>

            </article>


            <!-- RELATED NEWS -->

            <?php if (!empty($relatedNews)): ?>

                <section class="related-news-section">

                    <div class="related-news-heading">
                        <h2>সম্পর্কিত সংবাদ</h2>
                    </div>

                    <div class="related-news-grid">

                        <?php foreach ($relatedNews as $related): ?>

                            <?php
                            $relatedImage = article_image_url(
                                $related["image"] ?? ""
                            );
                            ?>

                            <article class="related-news-card">

                                <a href="<?php echo article_e(news_url($related["slug"])); ?>">

                                    <?php if ($relatedImage !== ""): ?>

                                        <img
                                            src="<?php echo article_e($relatedImage); ?>"
                                            alt="<?php echo article_e($related["title"]); ?>"
                                            loading="lazy"
                                            decoding="async"
                                            onerror="this.style.display='none';"
                                        >

                                    <?php endif; ?>

                                    <h3>
                                        <?php echo article_e($related["title"]); ?>
                                    </h3>

                                </a>

                            </article>

                        <?php endforeach; ?>

                    </div>

                </section>

            <?php endif; ?>

        </div>

    </div>

</main>


<style>

/* ARTICLE */

.article-layout {
    max-width: 1050px;
    margin: 30px auto 55px;
}

.news-article {
    background: #fff;
    padding: 28px;
    border: 1px solid #e8e8e8;
    border-radius: 9px;
}

.article-labels {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 16px;
}

.article-category,
.article-special-label,
.article-video-label,
.article-photo-label {
    display: inline-block;
    padding: 6px 11px;
    color: #fff;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
}

.article-category,
.article-special-label {
    background: #b30000;
}

.article-video-label {
    background: #202020;
}

.article-photo-label {
    background: #176b2c;
}

.article-title {
    margin: 0 0 15px;
    color: #171717;
    font-size: 34px;
    line-height: 1.55;
    font-weight: 800;
}

.article-headline {
    color: #555;
    font-size: 18px;
    line-height: 1.8;
    margin: 0 0 18px;
}

.article-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 20px;
    padding: 13px 0;
    border-top: 1px solid #eee;
    border-bottom: 1px solid #eee;
    color: #777;
    font-size: 13px;
}


/* IMAGE */

.article-featured-image {
    margin: 24px 0;
}

.article-featured-image img {
    display: block;
    width: 100%;
    max-height: 600px;
    object-fit: contain;
    background: #f5f5f5;
    border-radius: 7px;
}

.article-featured-image figcaption {
    margin-top: 8px;
    color: #777;
    font-size: 12px;
    text-align: center;
}


/* VIDEO */

.article-video-wrapper {
    position: relative;
    width: 100%;
    aspect-ratio: 16 / 9;
    margin: 25px 0;
    overflow: hidden;
    background: #111;
    border-radius: 8px;
}

.article-video-wrapper iframe,
.article-video-wrapper video {
    display: block;
    width: 100%;
    height: 100%;
    border: 0;
    object-fit: contain;
}


/* CONTENT */

.article-content {
    color: #222;
    font-size: 18px;
    line-height: 2;
    overflow-wrap: anywhere;
}

.article-content p {
    margin: 0 0 20px;
}

.article-content img {
    display: block;
    max-width: 100%;
    height: auto;
    margin: 20px auto;
}

.article-content iframe {
    max-width: 100%;
}

.article-content h2,
.article-content h3 {
    line-height: 1.6;
    margin: 25px 0 12px;
}


/* SOURCE */

.article-source {
    margin-top: 28px;
    padding: 15px 17px;
    background: #f7f7f7;
    border-left: 4px solid #b30000;
    line-height: 1.8;
}

.article-source a {
    margin-left: 7px;
    color: #b30000;
    font-weight: 700;
    text-decoration: none;
}

.article-source a:hover {
    text-decoration: underline;
}


/* SHARE */

.article-share {
    margin-top: 28px;
    padding-top: 20px;
    border-top: 1px solid #eee;
}

.article-share-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 12px;
}

.article-share-buttons a,
.article-share-buttons button {
    display: inline-block;
    padding: 9px 15px;
    border: 0;
    border-radius: 5px;
    background: #222;
    color: #fff;
    font: inherit;
    font-size: 13px;
    text-decoration: none;
    cursor: pointer;
}

.article-share-buttons a:first-child {
    background: #1877f2;
}

.article-share-buttons a:nth-child(2) {
    background: #168b48;
}

.copy-article-message {
    display: block;
    margin-top: 9px;
    color: #168b48;
    font-size: 13px;
}


/* RELATED */

.related-news-section {
    margin-top: 35px;
}

.related-news-heading {
    margin-bottom: 18px;
    padding-bottom: 12px;
    border-bottom: 3px solid #171717;
}

.related-news-heading h2 {
    margin: 0;
    padding-left: 12px;
    border-left: 5px solid #b30000;
    font-size: 24px;
}

.related-news-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
}

.related-news-card {
    overflow: hidden;
    background: #fff;
    border: 1px solid #e5e5e5;
    border-radius: 7px;
}

.related-news-card a {
    color: #171717;
    text-decoration: none;
}

.related-news-card img {
    display: block;
    width: 100%;
    height: 150px;
    object-fit: cover;
    background: #eee;
}

.related-news-card h3 {
    padding: 12px;
    margin: 0;
    font-size: 15px;
    line-height: 1.7;
}


/* MOBILE */

@media (max-width: 700px) {

    .article-layout {
        margin: 15px auto 35px;
    }

    .news-article {
        padding: 17px;
    }

    .article-title {
        font-size: 25px;
    }

    .article-headline {
        font-size: 16px;
    }

    .article-content {
        font-size: 16px;
        line-height: 1.9;
    }

    .related-news-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .related-news-card img {
        height: 110px;
    }

    .related-news-card h3 {
        font-size: 13px;
    }

}

</style>


<script>
document.addEventListener("DOMContentLoaded", function () {

    const copyButton = document.getElementById("copyArticleLink");
    const copyMessage = document.getElementById("copyArticleMessage");

    if (!copyButton) {
        return;
    }

    copyButton.addEventListener("click", async function () {

        const url = copyButton.dataset.url || window.location.href;

        try {

            await navigator.clipboard.writeText(url);

            copyMessage.textContent = "লিংক কপি হয়েছে।";

        } catch (error) {

            const input = document.createElement("textarea");
            input.value = url;
            document.body.appendChild(input);
            input.select();

            const copied = document.execCommand("copy");

            input.remove();

            copyMessage.textContent = copied
                ? "লিংক কপি হয়েছে।"
                : "লিংক কপি করা যায়নি।";

        }

    });

});
</script>


<?php

require_once __DIR__ . "/includes/footer.php";

?>
