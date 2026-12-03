<?php

require_once __DIR__ . "/config/config.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/functions.php";

date_default_timezone_set("Asia/Dhaka");


// =====================================================
// SEO
// =====================================================

$pageTitle = SITE_NAME . " — সর্বশেষ বাংলা সংবাদ";

$pageDescription =
    "ফুলছড়ি সমাচার — সত্যের পক্ষে, মানুষের পাশে। "
    . "ফুলছড়ি, গাইবান্ধা, জাতীয়, রাজনীতি, দুর্নীতি, "
    . "খেলাধুলা ও বিনোদনের সর্বশেষ সংবাদ।";

$canonicalUrl = site_url("/");
$ogImage = site_url("assets/logo.png");


// =====================================================
// NEWS FETCH HELPER
// =====================================================

$fetchNews = function (
    string $condition,
    string $orderBy,
    int $limit = 6
) use ($pdo): array {

    // These SQL fragments are fixed below, not user input.
    $allowedConditions = [
        "special" => "news.is_special = 1",
        "video" => "news.news_type = 'video'",
        "photo" => "news.news_type = 'photo'",
        "popular" => "1 = 1",
        "latest" => "1 = 1"
    ];

    $allowedOrders = [
        "popular" => "news.view_count DESC, news.published_at DESC, news.id DESC",
        "latest" => "news.published_at DESC, news.id DESC"
    ];

    if (!isset($allowedConditions[$condition])) {
        return [];
    }

    if (!isset($allowedOrders[$orderBy])) {
        return [];
    }

    $limit = max(1, min(20, $limit));

    $sql = "
        SELECT
            news.*,
            categories.name AS category_name,
            categories.slug AS category_slug
        FROM news
        INNER JOIN categories
            ON news.category_id = categories.id
        WHERE
            news.status = 'published'
            AND {$allowedConditions[$condition]}
        ORDER BY {$allowedOrders[$orderBy]}
        LIMIT {$limit}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
};


// =====================================================
// LOAD HOMEPAGE SECTIONS
// =====================================================

try {

    $specialNews = $fetchNews("special", "latest", 6);

    $videoNews = $fetchNews("video", "latest", 6);

    $photoNews = $fetchNews("photo", "latest", 6);

    $popularNews = $fetchNews("popular", "popular", 6);

    $latestNews = $fetchNews("latest", "latest", 12);

} catch (PDOException $exception) {

    error_log(
        "Homepage news query error: " .
        $exception->getMessage()
    );

    $specialNews = [];
    $videoNews = [];
    $photoNews = [];
    $popularNews = [];
    $latestNews = [];

}


// =====================================================
// HEADER
// =====================================================

require_once __DIR__ . "/includes/header.php";



// =====================================================
// HOMEPAGE
// =====================================================

?>

<style>

/* =====================================================
   HOMEPAGE SECTIONS
===================================================== */

.home-news-section {

    margin: 35px 0 45px;

}

.premium-section-title {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 15px;

    margin-bottom: 22px;

    padding-bottom: 13px;

    border-bottom: 3px solid #171717;

}

.premium-section-title h2 {

    margin: 0;

    padding-left: 13px;

    border-left: 5px solid #b30000;

    color: #171717;

    font-size: 27px;

    font-weight: 800;

}

.premium-section-title a {

    color: #b30000;

    text-decoration: none;

    font-size: 14px;

    font-weight: 700;

    white-space: nowrap;

}

.premium-section-title a:hover {

    text-decoration: underline;

}


/* =====================================================
   NEWS GRID
===================================================== */

.premium-news-grid {

    display: grid;

    grid-template-columns: repeat(3, minmax(0, 1fr));

    gap: 23px;

}

.premium-photo-card {

    min-width: 0;

    overflow: hidden;

    background: #fff;

    border: 1px solid #e5e5e5;

    border-radius: 9px;

    transition: transform .2s ease, box-shadow .2s ease;

}

.premium-photo-card:hover {

    transform: translateY(-4px);

    box-shadow: 0 9px 25px rgba(0,0,0,.10);

}


/* =====================================================
   IMAGE
===================================================== */

.photo-card-image {

    position: relative;

    height: 215px;

    overflow: hidden;

    background: #eee;

}

.photo-card-image > a:first-child {

    display: block;

    width: 100%;

    height: 100%;

}

.photo-card-image > a:first-child img {

    width: 100%;

    height: 100%;

    object-fit: cover;

    display: block;

    transition: transform .35s ease;

}

.premium-photo-card:hover .photo-card-image img {

    transform: scale(1.045);

}

.photo-card-no-image {

    display: flex;

    justify-content: center;

    align-items: center;

    width: 100%;

    height: 100%;

    background: linear-gradient(135deg, #252525, #555);

    color: #fff;

    font-size: 19px;

    font-weight: 800;

}

.photo-card-logo {

    position: absolute;

    top: 10px;

    right: 10px;

    width: 43px;

    height: 43px;

    padding: 4px;

    background: #fff;

    border-radius: 50%;

    box-shadow: 0 2px 9px rgba(0,0,0,.2);

}

.photo-card-logo img {

    width: 100%;

    height: 100%;

    object-fit: contain;

}


/* =====================================================
   CATEGORY AND BADGES
===================================================== */

.photo-card-category {

    position: absolute;

    bottom: 12px;

    left: 12px;

    padding: 6px 11px;

    background: #b30000;

    color: #fff;

    border-radius: 4px;

    text-decoration: none;

    font-size: 12px;

    font-weight: 700;

}

.news-type-badge {

    position: absolute;

    top: 12px;

    left: 12px;

    padding: 6px 10px;

    border-radius: 4px;

    color: #fff;

    font-size: 12px;

    font-weight: 800;

}

.special-badge {

    background: #b30000;

}

.video-badge {

    background: #111827;

}

.photo-badge {

    background: #176b2c;

}


/* =====================================================
   CARD CONTENT
===================================================== */

.photo-card-content {

    padding: 17px;

}

.photo-card-title {

    margin: 0 0 10px;

    font-size: 19px;

    line-height: 1.6;

    font-weight: 800;

}

.photo-card-title a {

    color: #171717;

    text-decoration: none;

}

.photo-card-title a:hover {

    color: #b30000;

}

.photo-card-headline {

    margin: 0 0 14px;

    color: #555;

    font-size: 14px;

    line-height: 1.8;

}

.photo-card-meta {

    display: flex;

    justify-content: space-between;

    flex-wrap: wrap;

    gap: 7px;

    padding-top: 11px;

    border-top: 1px solid #eee;

    color: #777;

    font-size: 12px;

}

.photo-card-read {

    display: inline-block;

    margin-top: 14px;

    color: #b30000;

    text-decoration: none;

    font-size: 14px;

    font-weight: 800;

}

.photo-card-read:hover {

    text-decoration: underline;

}


/* =====================================================
   EMPTY STATE
===================================================== */

.home-empty {

    padding: 25px;

    background: #f8f8f8;

    border: 1px solid #e5e5e5;

    border-radius: 7px;

    color: #777;

    text-align: center;

    line-height: 1.8;

}


/* =====================================================
   POPULAR NEWS
===================================================== */

.popular-news-section {

    padding: 25px;

    background: #f8f8f8;

    border: 1px solid #e5e5e5;

    border-radius: 10px;

}

.popular-news-section .premium-section-title {

    margin-bottom: 22px;

}


/* =====================================================
   RESPONSIVE
===================================================== */

@media (max-width: 900px) {

    .premium-news-grid {

        grid-template-columns: repeat(2, minmax(0, 1fr));

        gap: 17px;

    }

}

@media (max-width: 600px) {

    .home-news-section {

        margin: 25px 0 35px;

    }

    .premium-news-grid {

        grid-template-columns: 1fr;

        gap: 17px;

    }

    .photo-card-image {

        height: 230px;

    }

    .premium-section-title h2 {

        font-size: 21px;

    }

    .photo-card-title {

        font-size: 18px;

    }

    .popular-news-section {

        padding: 14px;

    }

}

</style>


<main class="main-content">

    <div class="container">


        <!-- =================================================
             SPECIAL NEWS
        ================================================== -->

        <section class="home-news-section">

            <div class="premium-section-title">

                <h2>বিশেষ সংবাদ</h2>

                <a href="<?php echo e(site_url("search")); ?>">
                    সব সংবাদ →
                </a>

            </div>

            <?php $renderNewsCards($specialNews); ?>

        </section>


        <!-- =================================================
             VIDEO NEWS
        ================================================== -->

        <section class="home-news-section">

            <div class="premium-section-title">

                <h2>ভিডিও সংবাদ</h2>

                <a href="<?php echo e(site_url("search")); ?>">
                    আরও ভিডিও →
                </a>

            </div>

            <?php $renderNewsCards($videoNews, "video"); ?>

        </section>


        <!-- =================================================
             PHOTO NEWS
        ================================================== -->

        <section class="home-news-section">

            <div class="premium-section-title">

                <h2>ছবি সংবাদ</h2>

                <a href="<?php echo e(site_url("search")); ?>">
                    আরও ছবি →
                </a>

            </div>

            <?php $renderNewsCards($photoNews, "photo"); ?>

        </section>


        <!-- =================================================
             POPULAR NEWS
        ================================================== -->

        <section class="home-news-section popular-news-section">

            <div class="premium-section-title">

                <h2>জনপ্রিয় সংবাদ</h2>

                <a href="<?php echo e(site_url("search")); ?>">
                    সব সংবাদ →
                </a>

            </div>

            <?php $renderNewsCards($popularNews); ?>

        </section>


        <!-- =================================================
             LATEST NEWS
        ================================================== -->

        <section class="home-news-section">

            <div class="premium-section-title">

                <h2>সর্বশেষ সংবাদ</h2>

                <a href="<?php echo e(site_url("search")); ?>">
                    সব সংবাদ →
                </a>

            </div>

            <?php $renderNewsCards($latestNews); ?>

        </section>


    </div>

</main>


<?php

require_once __DIR__ . "/includes/footer.php";

?>
