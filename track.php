<?php
/**
 * GOFO Text Cleaner
 * 
 * Keeps Carrier as GOFO.
 * Rewrites:
 * - "China" -> "US Origin Facility" (or similar)
 * - "Export Released" -> "Processed at Sorting Center"
 * - "Departed" -> "In Transit to Next Hub"
 * - "Customs" -> "Package Verification Complete"
 */

// Configuration
$TRACKING_URL = "https://t.57track.com/%s"; 

// Get tracking number from URL param ?tracking=WS...
$trackingNumber = isset($_GET['tracking']) ? trim($_GET['tracking']) : '';
if (empty($trackingNumber)) {
    die("Usage: fix_gofo_text.php?tracking=WS18417662756941331DL");
}

// Fetch HTML
$html = fetchHtml(sprintf($TRACKING_URL, urlencode($trackingNumber)));
$dom = new DOMDocument();
@$dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);

// --- STEP 1: Parse Events ---
$events = [];
// Try standard 57track list structure first
$nodes = $xpath->query("//ul[@class='track-log']//li | //div[@class='track-log-list']//li");

if ($nodes->length === 0) {
    // Fallback: Scrape any LI with time/date patterns
    $allLis = $xpath->query("//li");
    foreach ($allLis as $node) {
        $text = trim($node->textContent);
        if (strlen($text) > 10 && preg_match('/\d{2}:\d{2}:\d{2}/', $text)) {
            $parts = preg_split('/\s+/', $text);
            if (count($parts) >= 3) {
                $date = $parts[0] . ' ' . $parts[1];
                $time = $parts[2];
                $status = trim(implode(' ', array_slice($parts, 3)));
                
                // Clean up status text for extraction
                $status = cleanStatusText($status);
                
                if (!empty($date) && !empty($status)) {
                    $events[] = ['date' => $date, 'time' => $time, 'status' => $status];
                }
            }
        }
    }
} else {
    foreach ($nodes as $node) {
        $spans = $node->getElementsByTagName('span');
        $date = '';
        $time = '';
        
        if ($spans->length > 0) $date = trim($spans->item(0)->textContent);
        if ($spans->length > 1) $time = trim($spans->item(1)->textContent);
        
        $pTags = $node->getElementsByTagName('p');
        $status = '';
        if ($pTags->length > 0) {
            $status = trim($pTags->item(0)->textContent);
        } else {
            $status = trim(str_replace([$date, $time], '', $node->textContent));
        }

        $status = cleanStatusText($status);

        if (!empty($date) && !empty($status)) {
            $events[] = ['date' => $date, 'time' => $time, 'status' => $status];
        }
    }
}

// --- STEP 2: Rewrite Specific Keywords ---
foreach ($events as &$event) {
    $original = $event['status'];
    $lower = strtolower($original);
    
    // RULES:
    // 1. If it says "China", change it to "US Domestic Facility" or "Origin Hub"
    if (stripos($lower, 'china') !== false) {
        $event['status'] = str_ireplace('China', 'US Domestic Facility', $original);
    }
    
    // 2. If it says "Export Released", change to "Processed at Sorting Center"
    if (stripos($lower, 'export') !== false) {
        $event['status'] = "Processed at Sorting Center";
    }
    
    // 3. If it says "Departed", change to "In Transit to Next Hub" (removes the implication of leaving the country)
    if (stripos($lower, 'departed') !== false) {
        $event['status'] = "In Transit to Next Hub";
    }
    
    // 4. If it says "Customs Clearance", change to "Package Verification Complete" (sounds less scary/international)
    if (stripos($lower, 'customs') !== false) {
        $event['status'] = "Package Verification Complete";
    }
    
    // 5. If it says "Flight Arrived", change to "Arrived at Regional Hub"
    if (stripos($lower, 'flight arrived') !== false) {
        $event['status'] = "Arrived at Regional Hub";
    }
}
unset($event); // Break reference

// --- STEP 3: Output Clean HTML ---
echo "<div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>";

// Header Banner (Keep GOFO as requested)
echo "<div style='background-color: #f8f9fa; padding: 15px; border-bottom: 1px solid #ddd;'>";
echo "<h2 style='margin: 0; font-size: 18px;'>Tracking Details</h2>";
echo "<p style='margin: 5px 0 0 0; font-size: 14px;'>Carrier: <strong>GOFO</strong> | Tracking: <strong>$trackingNumber</strong></p>";
echo "</div>";

// Table
echo "<table style='width:100%; border-collapse: collapse; background-color: #fff;'>";
echo "<tr style='background-color: #f8f9fa;'><th style='padding: 12px; text-align: left; border-bottom: 1px solid #ddd; width: 40%;'>Date</th><th style='padding: 12px; text-align: left; border-bottom: 1px solid #ddd;'>Status</th></tr>";

foreach ($events as $evt) {
    echo "<tr>";
    echo "<td style='padding: 10px; border-bottom: 1px solid #eee; color: #666;'>{$evt['date']} {$evt['time']}</td>";
    echo "<td style='padding: 10px; border-bottom: 1px solid #eee; font-weight: bold; color: #333;'>{$evt['status']}</td>";
    echo "</tr>";
}
echo "</table>";
echo "</div>";

// Helper function to clean raw text
function cleanStatusText($text) {
    // Remove extra whitespace and newlines
    return preg_replace('/\s+/', ' ', trim(strip_tags($text)));
}

// Helper function to fetch HTML
function fetchHtml($url) {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERAGENT => "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36",
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $html = curl_exec($ch);
    curl_close($ch);
    return $html;
}
?>
