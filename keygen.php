<?php
/**
 * Estraha License Generator (Keygen)
 * 
 * This script generates active licenses for the Estraha application.
 * It uses the same constants and logic found in the application's license/ folder.
 */

// --- Configuration (Must match the app's license/config.php) ---
const SECRET_KEY = 'ac5b79734da7c19ce772a103bc670f9c56d285483820d5006bdf39aea98ebcbd2c1a5f284a92c5c1f1375687569d646baa993311da0dac037e3b2e9592b16904';
const VERSION    = 1;

// --- Helper Functions (From license/utils.php) ---

function b64url_encode(string $bin): string {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

/**
 * Generates a license token for a given Request Code.
 * 
 * @param string $requestCode The Request Code from the application (e.g., XXXXX-XXXXX-XXXXX-XXXXX-XXXXX)
 * @param string $type License type (e.g., 'Lifetime', 'Trial')
 * @param int $expiryDays Days until expiry (0 for lifetime)
 * @param string $issuedTo Name of the licensee
 * @return string The generated license token
 */
function generate_license(string $requestCode, string $type = 'Lifetime', int $expiryDays = 0, string $issuedTo = 'User'): string {
    $requestCode = strtoupper(trim($requestCode));
    
    $issueDate = time();
    $expiryDate = ($expiryDays > 0) ? ($issueDate + ($expiryDays * 86400)) : 0;
    
    // Payload structure required by LicenseManager::verifyToken: r, t, e, i, v
    $payload = [
        'r' => $requestCode,       // Request Code
        't' => $type,              // Type
        'e' => $expiryDate,        // Expiry (timestamp or 0)
        'i' => $issueDate,         // Issue Date (timestamp)
        'v' => VERSION             // Version
    ];
    
    $payloadJson = json_encode($payload);
    $payloadB64  = b64url_encode($payloadJson);
    
    // Generate HMAC signature using the SECRET_KEY
    $signatureBin = hash_hmac('sha256', $payloadB64, SECRET_KEY, true);
    $signatureB64 = b64url_encode($signatureBin);
    
    // Format: LKV1.<payloadB64>.<sigB64>
    return "LKV1." . $payloadB64 . "." . $signatureB64;
}

// --- CLI Interface ---

if (php_sapi_name() === 'cli' || isset($_GET['request_code'])) {
    $requestCode = $argv[1] ?? $_GET['request_code'] ?? null;
    $days = (int)($argv[2] ?? $_GET['days'] ?? 0);
    $name = $argv[3] ?? $_GET['name'] ?? 'Admin';

    if (!$requestCode) {
        echo "Usage: php keygen.php <REQUEST_CODE> [EXPIRY_DAYS] [NAME]\n";
        echo "Example: php keygen.php ABCDE-12345-FGHIJ-67890-KLMNO 365 \"My Server\"\n";
        exit(1);
    }

    $license = generate_license($requestCode, ($days > 0 ? 'Subscription' : 'Lifetime'), $days, $name);
    
    if (php_sapi_name() === 'cli') {
        echo "\n--- Estraha License Keygen ---\n";
        echo "Request Code: $requestCode\n";
        echo "Issued To:    $name\n";
        echo "Expiry:       " . ($days > 0 ? "$days days" : "Lifetime") . "\n";
        echo "-----------------------------\n";
        echo "License Key:\n\n";
        echo $license . "\n\n";
    } else {
        header('Content-Type: text/plain');
        echo $license;
    }
} else {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Estraha Keygen</title>
        <style>
            body { font-family: sans-serif; padding: 20px; line-height: 1.6; }
            input, button { padding: 10px; margin: 5px 0; width: 100%; max-width: 400px; display: block; }
            .result { background: #f4f4f4; padding: 15px; border-radius: 5px; word-break: break-all; margin-top: 20px; border: 1px solid #ccc; font-family: monospace; }
        </style>
    </head>
    <body>
        <h2>Estraha License Generator</h2>
        <form method="GET">
            <label>Request Code (from app):</label>
            <input type="text" name="request_code" placeholder="XXXXX-XXXXX-XXXXX-XXXXX-XXXXX" required>
            <label>Days (0 for Lifetime):</label>
            <input type="number" name="days" value="0">
            <label>Issued To:</label>
            <input type="text" name="name" value="Admin">
            <button type="submit">Generate License</button>
        </form>
        <?php if (isset($_GET['request_code'])): ?>
            <div class="result">
                <strong>Your License Key:</strong><br><br>
                <?php echo htmlspecialchars(generate_license($_GET['request_code'], ($_GET['days'] > 0 ? 'Subscription' : 'Lifetime'), (int)$_GET['days'], $_GET['name'])); ?>
            </div>
        <?php endif; ?>
    </body>
    </html>
    <?php
}
