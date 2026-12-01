<?php
/**
 * Plugin-wide constants.
 *
 * Key constants' values are stored data and never change. OPENSSL_KEYTYPE_RSA is
 * used inline in Keypair::generate(), so this file loads without ext-openssl.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

/* ---------- Identity ---------- */

/**
 * Plugin name, passed into UI strings as a placeholder so it is never translated.
 */
const PLUGIN_NAME = 'WP Mail DKIM Sign';

/* ---------- Capabilities ---------- */

const CAP_MANAGE = 'manage_options';

/* ---------- Cryptography ---------- */

const KEY_BITS = 2048;

// Longest single string in a TXT record (RFC 1035).
const TXT_CHUNK_LENGTH = 255;

/* ---------- Formatting ---------- */

const DATE_FORMAT = 'Y-m-d H:i:s T';

/* ---------- Admin menu ---------- */

const MENU_SLUG = 'wpmail-dkim-sign';

const TAB_SETUP  = 'setup';
const TAB_VERIFY = 'verify';

/* ---------- wp_options row keys ---------- */

const OPTION_PREFIX   = 'wpdkm_';
const OPT_SETTINGS    = 'wpdkm_settings';
const OPT_KEYPAIR     = 'wpdkm_keypair';
const OPT_SETUP_STATE = 'wpdkm_setup_state';
const OPT_DNS_MONITOR = 'wpdkm_dns_monitor';

// Fingerprint of the last record confirmed to match; kept through a state reset.
const OPT_DNS_VALIDATED = 'wpdkm_dns_validated';

/* ---------- Setup states, in order (stored values) ---------- */

const SETUP_STATE_UNCONFIGURED    = 'unconfigured';
const SETUP_STATE_KEY_GENERATED   = 'key-generated';
const SETUP_STATE_DNS_VALIDATED   = 'dns-validated';
const SETUP_STATE_SIGNING_ENABLED = 'signing-enabled';

/* ---------- Daily DNS re-check ---------- */

const CRON_DAILY_DNS_CHECK = 'wpdkm_daily_dns_check';

// Consecutive definite failures before the state drops back to key-generated.
const DNS_FAILURES_BEFORE_REGRESS = 2;

/* ---------- Field names inside the wpdkm_settings row ---------- */

const SETTING_DOMAIN              = 'domain';
const SETTING_SELECTOR            = 'selector';
const SETTING_ENABLED             = 'enabled';
const SETTING_REMOVE_ON_UNINSTALL = 'remove_on_uninstall';

/* ---------- Settings defaults ---------- */

const DEF_SELECTOR            = 'website';
const DEF_ENABLED             = false;
const DEF_REMOVE_ON_UNINSTALL = false;

// PHPMailer hardcodes c=relaxed/simple in DKIM_Add(); display only, not passed to PHPMailer.
const PHPMAILER_CANONICALISATION = 'relaxed/simple';

/* ---------- Test email ---------- */

const TEST_SENDER_LOCAL_PART = 'wpdkm-test';

/* ---------- admin-post.php action names ---------- */

const ACTION_SAVE           = 'wpdkm_save';
const ACTION_GENERATE_KEY   = 'wpdkm_generate_key';
const ACTION_REGENERATE_KEY = 'wpdkm_regenerate_key';
const ACTION_DELETE_KEY     = 'wpdkm_delete_key';
const ACTION_TEST_EMAIL     = 'wpdkm_test_email';
const ACTION_CHECK_DNS      = 'wpdkm_check_dns';

/* ---------- Nonce names ---------- */

const NONCE_SAVE           = 'wpdkm_save_nonce';
const NONCE_GENERATE_KEY   = 'wpdkm_generate_key_nonce';
const NONCE_REGENERATE_KEY = 'wpdkm_regenerate_key_nonce';
const NONCE_DELETE_KEY     = 'wpdkm_delete_key_nonce';
const NONCE_TEST_EMAIL     = 'wpdkm_test_email_nonce';
const NONCE_CHECK_DNS      = 'wpdkm_check_dns_nonce';

/* ---------- Admin notice query-string values ---------- */

const NOTICE_QUERY_PARAM            = 'wpdkm_notice';
const NOTICE_SAVED                  = 'saved';
const NOTICE_INVALID                = 'invalid';
const NOTICE_KEY_GENERATED          = 'key-generated';
const NOTICE_KEY_REPLACED           = 'key-replaced';
const NOTICE_KEY_DELETED            = 'key-deleted';
const NOTICE_KEY_ERROR              = 'key-error';
const NOTICE_KEY_EXISTS             = 'key-exists';
const NOTICE_KEY_DELETE_FAILED      = 'key-delete-failed';
const NOTICE_SAVE_FAILED            = 'save-failed';
const NOTICE_TEST_SENT              = 'test-sent';
const NOTICE_TEST_FAILED            = 'test-failed';
const NOTICE_TEST_INVALID_RECIPIENT = 'test-invalid-recipient';
const NOTICE_DNS_CHECKED            = 'dns-checked';

/* ---------- Signing skip reasons ---------- */

const SKIP_NOT_PHPMAILER     = 'not-phpmailer';
const SKIP_DISABLED          = 'disabled';
const SKIP_NO_KEY            = 'no-key';
const SKIP_ALREADY_SIGNED    = 'already-signed';
const SKIP_FROM_UNPARSEABLE  = 'from-unparseable';
const SKIP_FROM_MISMATCH     = 'from-mismatch';
const SKIP_HOOK_DID_NOT_FIRE = 'hook-did-not-fire';

/* ---------- DNS check statuses ---------- */

const DNS_MATCH                   = 'match';
const DNS_MISMATCH                = 'mismatch';
const DNS_NXDOMAIN                = 'nxdomain';
const DNS_PARSE_ERROR             = 'parse_error';
const DNS_NO_LOCAL_KEY            = 'no_local_key';
const DNS_DOUBLED_ZONE            = 'doubled_zone';
const DNS_MISSING_DOMAINKEY_LABEL = 'missing_domainkey_label';
const DNS_LOOKUP_FAILED           = 'lookup_failed';
const DNS_MULTIPLE_RECORDS        = 'multiple_records';

/* ---------- Transient key prefixes + TTLs ---------- */

const TRANSIENT_CAPTURE_PREFIX   = 'wpdkm_capture_';
const TRANSIENT_DNS_CHECK_PREFIX = 'wpdkm_dns_check_';
const TRANSIENT_ZONE_PREFIX      = 'wpdkm_zone_';
const VERIFY_RESULT_TTL          = 30 * MINUTE_IN_SECONDS;
const ZONE_CACHE_TTL             = DAY_IN_SECONDS;

// Stored in the zone cache in place of null, which get_transient() can't tell from a miss.
const ZONE_CACHE_NOT_FOUND = '__null__';

/* ---------- Hook priorities ---------- */

const SIGNER_PRIORITY  = 10;
const CAPTURE_PRIORITY = 999;

/* ---------- GitHub auto-updater ---------- */

const UPDATER_GITHUB_REPO = 'headwalluk/wpmail-dkim-sign';
