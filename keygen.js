const crypto = require('crypto');

/**
 * Estraha License Generator (Keygen) - Node.js
 * 
 * This script generates valid licenses for the Estraha application.
 * It mirrors the PHP logic found in license/License.php and license/utils.php.
 */

// --- Configuration (Extracted from license/config.php) ---
const SECRET_KEY = 'ac5b79734da7c19ce772a103bc670f9c56d285483820d5006bdf39aea98ebcbd2c1a5f284a92c5c1f1375687569d646baa993311da0dac037e3b2e9592b16904';
const VERSION = 1;

/**
 * Base64Url encoding (RFC 4648)
 */
function b64urlEncode(data) {
    return Buffer.from(data)
        .toString('base64')
        .replace(/\+/g, '-')
        .replace(/\//g, '_')
        .replace(/=+$/, '');
}

/**
 * Generates a license token for a given Request Code.
 * 
 * @param {string} requestCode The Request Code from the application (e.g., XXXXX-XXXXX-...)
 * @param {string} type License type ('L' for Lifetime, 'A' for Annual)
 * @param {number} expiryDays Days until expiry (if Annual)
 * @returns {string} The formatted license token
 */
function generateLicense(requestCode, type = 'L', expiryDays = 0) {
    const rCode = requestCode.trim().toUpperCase();
    const issueDate = Math.floor(Date.now() / 1000);
    const expiryDate = expiryDays > 0 ? issueDate + (expiryDays * 86400) : 0;

    // Payload structure required by PHP: r, t, e, i, v
    // t must be 'L' (Lifetime) or 'A' (Annual)
    const payload = {
        r: rCode,
        t: type,
        e: expiryDate,
        i: issueDate,
        v: VERSION
    };

    const payloadJson = JSON.stringify(payload);
    const payloadB64 = b64urlEncode(payloadJson);

    // Generate HMAC-SHA256 signature
    const signatureBin = crypto
        .createHmac('sha256', SECRET_KEY)
        .update(payloadB64)
        .digest();
    
    const signatureB64 = b64urlEncode(signatureBin);

    // Final License Format: LKV1.<payload>.<signature>
    return `LKV1.${payloadB64}.${signatureB64}`;
}

// --- Execution ---
const requestCode = process.argv[2] || "RHAYW-25WSH-PHFAD-DSL3X-4XCBH";
const days = parseInt(process.argv[3]) || 0;
const type = days > 0 ? 'A' : 'L';

console.log("--- Estraha License Keygen (Node.js) ---");
console.log(`Request Code: ${requestCode}`);
console.log(`Type:         ${type === 'L' ? 'Lifetime (L)' : 'Annual (A) - ' + days + ' days'}`);
console.log("---------------------------------------");
console.log("Generated License Key:\n");
console.log(generateLicense(requestCode, type, days));
console.log("\n---------------------------------------");
