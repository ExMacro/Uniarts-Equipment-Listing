<?php
header('X-Content-Type-Options: nosniff');
date_default_timezone_set('Europe/Helsinki');

$lang = $_GET['lang'] ?? 'fi';
$supportedLanguages = ['fi', 'sv', 'en'];
if (!in_array($lang, $supportedLanguages)) {
    $lang = 'fi';
}

$translations = [
    'fi' => [
        'default_title' => 'Laitteisto',
        'help_text'    => 'Tarvitsetko lisää apua?',
        'contact_text' => 'Sähköposti: ',
        'help_portal_text' => 'Portaali: ',
        'phone_text'   => 'Puhelin: ',
        'no_image'     => 'Ei kuvaa',
        'no_items'     => 'Laitteita ei löytynyt.',
        'no_location'  => 'Ei sijaintia',
        'total'        => 'Yhteensä',
        'available'    => 'Vapaana',
        'next_free'    => 'Palautuu',
        'next_reservation' => 'Seuraava varaus alkaa',
        'api_error'    => 'Laitetietojen haku epäonnistui. Yritä hetken päästä uudelleen.',
        'lang_bar_label' => 'Kielivalinta',
        'reservable'   => 'Lainattavissa',
        'premises_only' => 'Käytettävissä vain tiloissa',
        'loan_link'    => 'Pyydä lainaan',
        'loan_fields'  => ['Laite', 'Sijainti', 'Määrä', 'Lainan alku', 'Lainan loppu', 'Käyttötarkoitus', 'Nimi ja yksikkö'],
    ],
    'sv' => [
        'default_title' => 'Utrustning',
        'help_text'    => 'Behöver du mer hjälp?',
        'contact_text' => 'E-post: ',
        'help_portal_text' => 'Portal: ',
        'phone_text'   => 'Telefon: ',
        'no_image'     => 'Ingen bild',
        'no_items'     => 'Ingen utrustning hittades.',
        'no_location'  => 'Ingen plats',
        'total'        => 'Totalt',
        'available'    => 'Lediga',
        'next_free'    => 'Återlämnas',
        'next_reservation' => 'Nästa bokning börjar',
        'api_error'    => 'Det gick inte att hämta utrustningen. Försök igen om en stund.',
        'lang_bar_label' => 'Språkval',
        'reservable'   => 'Kan lånas',
        'premises_only' => 'Kan endast användas i lokalerna',
        'loan_link'    => 'Be om lån',
        'loan_fields'  => ['Utrustning', 'Plats', 'Antal', 'Lånet börjar', 'Lånet slutar', 'Användning', 'Namn och enhet'],
    ],
    'en' => [
        'default_title' => 'Equipment',
        'help_text'    => 'Do you need more help?',
        'contact_text' => 'Email: ',
        'help_portal_text' => 'Portal: ',
        'phone_text'   => 'Phone: ',
        'no_image'     => 'No image',
        'no_items'     => 'No equipment found.',
        'no_location'  => 'No location',
        'total'        => 'Total',
        'available'    => 'Available',
        'next_free'    => 'Due back',
        'next_reservation' => 'Next reservation starts',
        'api_error'    => 'Could not load the equipment list. Please try again shortly.',
        'lang_bar_label' => 'Language selection',
        'reservable'   => 'Available for loan',
        'premises_only' => 'For use on the premises only',
        'loan_link'    => 'Request a loan',
        'loan_fields'  => ['Equipment', 'Location', 'Quantity', 'Loan starts', 'Loan ends', 'Purpose', 'Name and department'],
    ],
];
$t = $translations[$lang];

require_once __DIR__ . '/../src/trail.php';

// Trail API settings and site-specific texts, see config/config.example.php
$code = '';
$trail_items_baseurl = '';
$site = [];
$configFile = __DIR__ . '/../config/config.php';
if (is_file($configFile)) {
    require_once $configFile;
}

// A site text is either one string or a list of strings by language
function site_text(array $site, string $key, string $lang): string {
    $value = $site[$key] ?? '';
    if (is_array($value)) {
        $value = $value[$lang] ?? reset($value) ?: '';
    }
    return trim((string)$value);
}

$siteTitle   = site_text($site, 'title', $lang);
$helpEmail   = site_text($site, 'help_email', $lang);
$helpPortal  = site_text($site, 'help_portal', $lang);
$phone       = site_text($site, 'phone', $lang);
$phoneHours  = site_text($site, 'phone_hours', $lang);
$loanSubject = site_text($site, 'loan_subject', $lang);
$logo        = $site['logo'][$lang] ?? null;

// The logo is shown only if its file exists in public/, so a missing file
// never shows up as a broken image
if (!empty($logo['file']) && !is_file(__DIR__ . '/' . $logo['file'])) {
    error_log("Equipment listing: logo file public/{$logo['file']} not found, logo is hidden");
    $logo = null;
}

// Missing title or email do not stop the page: the title falls back to a
// general one, and without an email there are no loan links.
if ($siteTitle === '') {
    error_log("Equipment listing: \$site['title'] is not set in config/config.php");
    $siteTitle = $t['default_title'];
}
if ($helpEmail === '') {
    error_log("Equipment listing: \$site['help_email'] is not set in config/config.php, loan links are hidden");
}

function e(string $string): string {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

// Email link that opens a loan request with the equipment and location filled in.
// The other fields of the template are left for the borrower to fill in.
function loan_request_url(string $email, string $subject, string $equipment, string $location, array $t): string {
    $values = [$equipment, $location];
    $lines = [];
    foreach ($t['loan_fields'] as $i => $field) {
        $lines[] = $field . ': ' . ($values[$i] ?? '');
    }
    // rawurlencode: spaces must be %20, a + would show up in the message
    return 'mailto:' . $email
        . '?subject=' . rawurlencode($subject)
        . '&body=' . rawurlencode(implode("\r\n", $lines));
}

$error      = null;
$categories = [];
if (empty($code) || empty($trail_items_baseurl)) {
    // Exact reason to the PHP error log and visitors see only a generic error
    error_log('Equipment listing: $code or $trail_items_baseurl is not set in config/config.php');
    $error = $t['api_error'];
} else {
    // The API token decides which items are listed
    $items = trail_fetch_all($trail_items_baseurl, $code);
    if ($items === null) {
        $error = $t['api_error'];
    } else {
        // Skip items placed inside another item, such as parts of a kit
        $items = array_values(array_filter($items, fn($item) => !isset($item['location']['item'])));

        // Trail's "Reservable" setting (not in the API docs): 'loan' = Yes, '' or null = No
        $reservable   = array_values(array_filter($items, fn($item) => ($item['reservability'] ?? null) === 'loan'));
        $premisesOnly = array_values(array_filter($items, fn($item) => ($item['reservability'] ?? null) !== 'loan'));

        // Availability only for reservable items. If reservations fail, they are
        // still listed but without availability.
        $reservationsUrl = preg_replace('#/items/?$#', '/reservations', $trail_items_baseurl);
        $modelIds = array_map(fn($item) => $item['model']['id'] ?? 0, $reservable);
        $reservations = trail_fetch_reservations($reservationsUrl, $code, $modelIds);
        $reserved = $reservations === null ? null : reserved_by_model($reservable, $reservations, time());

        // Two collapsible categories, reservable first. Empty categories are not shown.
        // Only reservable items get the "Request a loan" link.
        $categories = array_values(array_filter([
            ['title' => $t['reservable'],    'loan' => true,  'groups' => group_equipment($reservable, $t['no_location'], $reserved)],
            ['title' => $t['premises_only'], 'loan' => false, 'groups' => group_equipment($premisesOnly, $t['no_location'])],
        ], fn($category) => $category['groups'] !== []));
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo e($lang); ?>">
<head>
    <title><?php echo e($siteTitle); ?></title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="styles.css">
    <?php // ?v= changes when the file changes, so browsers never use an old cached copy ?>
    <link rel="stylesheet" href="equipment.css?v=<?php echo filemtime(__DIR__ . '/equipment.css'); ?>">
</head>
<body>

<!-- Language selector -->
<nav class="lang-bar" aria-label="<?php echo e($t['lang_bar_label']); ?>">
    <div class="lang-bar-content">
        <?php
        $languageNames = ['fi' => 'Suomi', 'sv' => 'Svenska', 'en' => 'English'];
        foreach ($supportedLanguages as $language) {
            $class = ($language === $lang) ? "class='active'" : "";
            echo "<a href='?" . http_build_query(['lang' => $language]) . "' lang='" . e($language) . "' $class>"
                . $languageNames[$language] . "</a> ";
        }
        ?>
    </div>
</nav>

<!-- Header -->
<div class="header">
    <?php // The logo reloads the page in the same language, so all sections start closed again ?>
    <?php if (!empty($logo['file'])): ?>
    <a class="header-home" href="?<?php echo e(http_build_query(['lang' => $lang])); ?>">
        <img src="<?php echo e($logo['file']); ?>" alt="<?php echo e($logo['alt'] ?? ''); ?>">
    </a>
    <?php endif; ?>
    <span class="header-title" tabindex="0"><?php echo e($siteTitle); ?></span>
</div>

<div class="container">
<?php
if ($error !== null) {
    echo "<div class='device-section'><p>" . e($error) . "</p></div>";
} elseif (empty($categories)) {
    echo "<div class='device-section'><p>" . e($t['no_items']) . "</p></div>";
} else {
    foreach ($categories as $category) {
        // Collapsible category, closed at first. The title shows how many models it has.
        $modelCount = array_sum(array_map(fn($group) => count($group['items']), $category['groups']));
        echo "<details class='category'>";
        echo "<summary class='category-summary'><h1 class='room-title category-title'>" . e($category['title'])
            . " <span class='category-count'>(" . $modelCount . ")</span></h1></summary>";

        $groups = $category['groups'];
        $lastGroup = count($groups) - 1;
        foreach ($groups as $groupIndex => $group) {
            echo "<h2 class='room-title location-title' tabindex='0'>" . e($group['name']) . "</h2>";

            $lastItem = count($group['items']) - 1;
            foreach ($group['items'] as $itemIndex => $item) {
                $title = trim($item['manufacturer'] . ' ' . $item['model']);

                echo "<div class='device-section'>";
                echo "<h3 class='device-title' tabindex='0'>" . e($title) . "</h3>";
                echo "<div class='device-content'>";

                // Total, plus free count and next return date for reservable items
                echo "<div class='device-instructions'><div class='instructions' tabindex='0'>";
                // Model description from Trail, plain text with line breaks kept
                if ($item['description'] !== '') {
                    echo "<p class='device-description'>" . nl2br(e($item['description'])) . "</p>";
                }
                echo "<p>" . e($t['total']) . ' ' . (int)$item['quantity'];
                if ($item['available'] !== null) {
                    echo ' · ' . e($t['available']) . ' ' . (int)$item['available'];
                }
                echo "</p>";
                if ($item['available'] !== null && $item['available'] < $item['quantity'] && $item['next_free'] !== null) {
                    echo "<p>" . e($t['next_free']) . ' ' . e(date('j.n.Y', $item['next_free'])) . "</p>";
                }
                if ($item['next_reservation'] !== null) {
                    echo "<p>" . e($t['next_reservation']) . ' ' . e(date('j.n.Y', $item['next_reservation'])) . "</p>";
                }
                if ($category['loan'] && $helpEmail !== '') {
                    echo "<p><a href='" . e(loan_request_url($helpEmail, $loanSubject, $title, $group['name'], $t)) . "'>" . e($t['loan_link']) . "</a></p>";
                }
                echo "</div></div>";

                echo "<div class='device-images' tabindex='0'>";
                if ($item['image']) {
                    echo "<img src='" . e($item['image']) . "' alt='" . e($title) . "' loading='lazy'>";
                } else {
                    echo "<div class='instructions'><p>" . e($t['no_image']) . "</p></div>";
                }
                echo "</div>";
                echo "</div>";
                echo "</div>";

                if ($itemIndex < $lastItem) {
                    echo "<div class='device-spacer'></div>";
                }
            }

            if ($groupIndex < $lastGroup) {
                echo "<div class='device-spacer'></div>";
            }
        }
        echo "</details>";
    }
}
?>
</div>

<?php
// Footer with helpdesk contacts. Lines without a value are not shown,
// and the whole footer is left out if there are no contacts.
if ($helpPortal !== '' || $helpEmail !== '' || $phone !== '') {
    echo '<footer class="footer">';
    echo '<div class="footer-heading" tabindex="0">' . e($t['help_text']) . '</div>';
    if ($helpPortal !== '') {
        // The link text is only the site address, such as https://help.example.com
        $portalHost = parse_url($helpPortal, PHP_URL_HOST);
        $portalText = $portalHost ? parse_url($helpPortal, PHP_URL_SCHEME) . '://' . $portalHost : $helpPortal;
        echo '<div class="footer-contact" tabindex="0">' . e($t['help_portal_text']);
        echo '<a href="' . e($helpPortal) . '" target="_blank" rel="noopener noreferrer">' . e($portalText) . '</a>';
        echo '</div>';
    }
    if ($helpEmail !== '') {
        echo '<div class="footer-contact" tabindex="0">' . e($t['contact_text']);
        echo '<a href="mailto:' . e($helpEmail) . '">' . e($helpEmail) . '</a>';
        echo '</div>';
    }
    if ($phone !== '') {
        echo '<div class="footer-contact" tabindex="0">' . e($t['phone_text']);
        echo '<a href="tel:' . e(preg_replace('/[^+0-9]/', '', $phone)) . '">' . e($phone) . '</a>';
        if ($phoneHours !== '') {
            echo ' ' . e($phoneHours);
        }
        echo '</div>';
    }
    echo '</footer>';
}
?>

</body>
</html>
