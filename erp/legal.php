<?php
/**
 * Public legal pages — Terms of Service and Privacy Policy.
 * Reached without signing in, linked from login, installer and the app footer.
 * Signed-in users who have not accepted the current version get the
 * acceptance form at legal.php?accept=1.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/auth.php';

$doc = ($_GET['doc'] ?? 'terms') === 'privacy' ? 'privacy' : 'terms';
$user = null;
$justAccepted = false;
$acceptError = '';

try {
    $user = current_user();
} catch (Throwable $e) {
    $user = null;
}

$needsAcceptance = $user
    && (empty($user['terms_accepted_at']) || ($user['terms_version'] ?? '') !== TERMS_VERSION);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'accept') {
    csrf_check();
    if (!$user) {
        $acceptError = 'Sign in first, then accept the agreement.';
    } elseif (empty($_POST['agree'])) {
        $acceptError = 'Tick the box to confirm you have read and accept both documents.';
    } else {
        qx('UPDATE users SET terms_accepted_at = NOW(), terms_version = ? WHERE id = ?', [TERMS_VERSION, $user['id']]);
        audit('legal.accept', 'Accepted terms and privacy v' . TERMS_VERSION);
        $justAccepted = true;
        $needsAcceptance = false;
    }
}

$docs = [
    'terms' => [
        'label' => 'Terms of Service',
        'kicker' => 'SHEET LEGAL · T-01',
        'summary' => 'The agreement covering use of the Neon Cosmo business suite, your responsibilities as an operator, and the limits of our liability.',
        'sections' => [
            ['1. Who these terms are between', [
                'These Terms of Service ("Terms") are an agreement between you ("you", "the Operator") and ' . APP_LEGAL_NAME . ', a company registered in the Republic of Zambia with its registered office at Plot 24, Kabelenga Road, Lusaka ("Neon Cosmo", "we").',
                'You accept these Terms by installing the software, by ticking the acceptance box at installation or first sign-in, or by using the software in any way. If you do not accept them, do not install or use the software.',
                'If you accept on behalf of a company or other organisation, you confirm that you are authorised to bind that organisation, and "you" includes that organisation.',
            ]],
            ['2. What the software is', [
                'Neon Cosmo is a self-hosted business suite for inventory, sales, purchasing and double-entry bookkeeping. It runs on infrastructure you control (your own computer, your local network, or hosting you have contracted).',
                'We do not operate the server you install it on, we do not hold your business records on your behalf, and we are not a bookkeeper, auditor or tax agent. The software produces records and reports; the accuracy and legal sufficiency of those records remain your responsibility.',
                'Amounts are held in Zambian Kwacha (ZMW) by default and standard-rated VAT is applied at 16%. Both are configurable in Settings. Tax treatment, including zero-rating, exemptions and input VAT claims, must be confirmed with your own adviser or the Zambia Revenue Authority.',
            ]],
            ['3. Your account and credentials', [
                'You are responsible for every user account created in your installation, for the accuracy of the details entered, and for all activity performed under those accounts.',
                'You must keep the administrator password confidential, change the default password immediately after installation, and remove access promptly when a person stops working for you.',
                'You must not share accounts. Roles (administrator, manager, staff) control access to financial data; grant the least access each person needs.',
            ]],
            ['4. Your data stays yours', [
                'All business records you enter — contacts, products, stock movements, quotes, invoices, bills, payments and journal entries — belong to you. We claim no licence over them beyond what is needed for the software to function.',
                'You must keep your own backups. The software includes no automatic off-site backup. Losing a database that was not backed up is not a defect we are responsible for.',
                'You must have a lawful basis for the personal information you enter about customers and suppliers, and must handle it in line with the Privacy Policy and the Data Protection Act, 2021.',
            ]],
            ['5. Acceptable use', [
                'You must not use the software to record or facilitate transactions you know to be unlawful, including fraud, tax evasion, or trade in prohibited goods.',
                'You must not attempt to defeat the authentication or role controls, and must not resell, sublicense or represent the software as your own product.',
                'We may refuse support where a problem is caused by unauthorised changes to the code, by a host that does not meet the documented requirements, or by data you have edited directly in the database.',
            ]],
            ['6. Availability and changes', [
                'The software is supplied as installable code, not as a hosted service, so uptime depends on the machine or host you run it on. We do not promise uninterrupted availability.',
                'We may release updates that change the interface, add or remove features, or alter the database structure. Applying an update is your decision; take a backup before you do.',
                'These Terms may be revised. The version in force is shown on this page and by the acceptance box. Material changes require a fresh acceptance, and continued use after that constitutes agreement.',
            ]],
            ['7. Fees', [
                'Unless a separate written agreement says otherwise, the software is provided to you free of charge for your own business use, and no support, maintenance or hosting is included.',
                'You are responsible for your own costs: hosting, domain, electricity, internet, and any third-party service you connect.',
            ]],
            ['8. Warranty and liability', [
                'The software is provided "as is". To the extent permitted by the Laws of Zambia, we exclude all implied warranties, including fitness for a particular purpose and freedom from errors.',
                'To the extent permitted by law, we are not liable for indirect or consequential loss, loss of profit, loss of business, or loss or corruption of data. Where liability cannot be excluded, our total liability is limited to the amount you paid us for the software in the twelve months before the claim, which for a free installation is zero.',
                'Nothing in these Terms limits liability that cannot lawfully be limited, including liability for fraud or for death or personal injury caused by negligence.',
                'You remain solely responsible for statutory filings and payments to the Zambia Revenue Authority, NAPSA, the Workers\' Compensation Fund and any other authority, whether or not the software assists with them.',
            ]],
            ['9. Ending the agreement', [
                'You may stop using the software at any time. Because it is installed on your own infrastructure, ending the agreement does not delete your data — you control that, and should export or archive what you must keep.',
                'We may end this agreement if you materially breach it and do not remedy the breach within 14 days of written notice.',
                'Clauses on data ownership, warranty and liability, and governing law survive termination.',
            ]],
            ['10. Governing law', [
                'These Terms are governed by the Laws of Zambia. The courts of Zambia have exclusive jurisdiction over any dispute, and the parties will first attempt to resolve any dispute in good faith within 30 days of written notice.',
                'If any clause is held unenforceable, the rest of these Terms remain in force.',
            ]],
        ],
    ],
    'privacy' => [
        'label' => 'Privacy Policy',
        'kicker' => 'SHEET LEGAL · P-01',
        'summary' => 'What personal information the system holds, where it lives, how long it is kept, and the rights of the people it describes.',
        'sections' => [
            ['1. Who is responsible for the data', [
                'Neon Cosmo is installed and operated by you. For the business records you enter, you are the data controller and ' . APP_LEGAL_NAME . ' is not a processor, because we never receive that data.',
                'This policy explains what the software stores and the controls it gives you, so that you can meet your obligations under the Data Protection Act, 2021 ("the Act") and the Office of the Data Protection Commissioner.',
            ]],
            ['2. What the software stores', [
                'User accounts: username, full name, email address, role, active status, a one-way password hash (never the password itself), and the date and version of the Terms you accepted.',
                'Customer and supplier records: contact name, company, email, phone, address, tax numbers, payment terms and balance history.',
                'Transaction records: quotes, invoices, bills, goods receipts, payments, stock movements, journal entries and the audit log of who did what and when.',
                'Technical data: a session cookie holding your user id and a CSRF token, plus the web server\'s normal access logs (IP address, request, timestamp) kept by whoever runs the server.',
                'The software does not use advertising or analytics trackers, does not set marketing cookies, and does not send data to any third party. There are no embed scripts from external services.',
            ]],
            ['3. Why it is held', [
                'To authenticate users and enforce role-based access.',
                'To keep the accounting and inventory records of the business, including the audit trail required to explain a posted journal entry.',
                'To meet statutory record-keeping duties. Under Zambian tax law, accounting records and supporting documents must generally be kept for at least five years, and VAT records for the periods the VAT Act requires. The software never deletes posted documents automatically, so that you can meet those periods.',
            ]],
            ['4. Where it lives', [
                'All data is stored in the MySQL or MariaDB database you configure, on the machine or hosting account you choose. It never leaves that infrastructure as part of normal operation.',
                'If you host the software with a third party, that provider processes the data on your instructions and its own terms and security posture apply. Choose a host that meets your obligations under the Act.',
                'Access is controlled by your installation: sessions require a valid sign-in, passwords are hashed with bcrypt, and every form that changes data is protected by a per-session CSRF token.',
            ]],
            ['5. Who can see it', [
                'Users of your installation, limited by role. Administrators can see everything; managers can see financial reports and settings; staff see operational modules only.',
                'Your hosting provider, to the extent technically necessary to run the server.',
                'We do not receive, sell, rent or share your data. We have no access to your installation unless you send us a database export or credentials, which you should avoid doing with real personal data.',
            ]],
            ['6. How long it is kept', [
                'Accounting, tax and stock records: for the statutory retention period, then for as long as you need them.',
                'User accounts: while the person needs access, and afterwards in the audit trail, which records the action and user id of historical events.',
                'Sessions: until you sign out, the session expires, or the server clears them.',
                'You can delete a contact or product that is not referenced by posted documents; posted documents themselves should not be deleted for the retention period. Keep backups so the retention duty survives a hardware failure.',
            ]],
            ['7. Your rights and those of your contacts', [
                'People whose details you hold — customers, suppliers, employees — may ask to see, correct, or in some circumstances delete their personal information. Route those requests through you as the operator.',
                'The software supports this: contact records are editable, and a data export can be produced from the database by an administrator.',
                'A person may complain to the Office of the Data Protection Commissioner if they believe their data has been mishandled, and you should have an internal process for handling such a request before it reaches that stage.',
            ]],
            ['8. Security', [
                'Passwords are hashed with PHP\'s password_hash (bcrypt) and verified with password_verify; plaintext passwords are never stored or logged.',
                'Sessions are regenerated on sign-in, all mutating requests require a CSRF token, and every database query uses prepared statements.',
                'No system is perfectly secure. You must secure the host: HTTPS, a database account restricted to this database, a firewall, and current software. Report a suspected breach to the Data Protection Commissioner where the Act requires it.',
            ]],
            ['9. Children', [
                'The software is a business tool, not directed at children, and it should not be used to record personal information about a child unless that is necessary for a lawful business purpose such as a customer account held by a guardian.',
            ]],
            ['10. Contact and changes', [
                'Questions about this policy, or about the software\'s handling of data, go to privacy@neoncosmo.co.zm or ' . APP_LEGAL_NAME . ', Plot 24, Kabelenga Road, Lusaka, Zambia.',
                'This policy is version ' . TERMS_VERSION . '. Material changes are published here and require a fresh acceptance in the application.',
            ]],
        ],
    ],
];

$current = $docs[$doc];
$other = $doc === 'terms' ? 'privacy' : 'terms';
$effective = '15 November 2026';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($current['label']) ?> — <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
</head>
<body class="legal-body">
<div class="legal-wrap">
  <header class="legal-head">
    <div class="crumb"><span class="tick"></span><?= e($current['kicker']) ?></div>
    <div class="legal-head-row">
      <div>
        <p class="legal-brand"><a href="<?= e(BASE_URL) ?>/login.php">NEON COSMO</a></p>
        <h1><?= e($current['label']) ?></h1>
        <p class="page-sub"><?= e($current['summary']) ?></p>
      </div>
      <div class="legal-meta mono">
        Version <?= e(TERMS_VERSION) ?><br>
        Effective <?= e($effective) ?><br>
        <?= e(APP_LEGAL_NAME) ?><br>
        Lusaka, Zambia
      </div>
    </div>
    <nav class="legal-tabs">
      <a class="<?= $doc === 'terms' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/legal.php?doc=terms">Terms of Service</a>
      <a class="<?= $doc === 'privacy' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/legal.php?doc=privacy">Privacy Policy</a>
      <a href="<?= e(BASE_URL) ?>/<?= $user ? 'dashboard.php' : 'login.php' ?>"><?= $user ? 'Back to dashboard' : 'Sign in' ?></a>
    </nav>
  </header>

  <?php if ($acceptError): ?><div class="alert alert-error"><?= e($acceptError) ?></div><?php endif; ?>

  <?php if ($justAccepted): ?>
    <div class="alert alert-success">
      Agreement recorded — <?= e($current['label']) ?> v<?= e(TERMS_VERSION) ?> accepted. Your acceptance is stored against your user account.
    </div>
    <p><a class="btn btn-primary" href="<?= e(BASE_URL) ?>/dashboard.php">Continue to dashboard</a></p>
  <?php endif; ?>

  <div class="legal-grid">
    <aside class="legal-toc">
      <div class="crumb"><span class="tick"></span>CONTENTS</div>
      <ol>
        <?php foreach ($current['sections'] as $sec): ?>
          <?php $anchor = 's' . preg_replace('/\D/', '', explode('.', $sec[0])[0]); ?>
          <li><a href="#<?= e($anchor) ?>"><?= e($sec[0]) ?></a></li>
        <?php endforeach; ?>
      </ol>
      <p class="legal-toc-note">This document forms part of the agreement governing your use of Neon Cosmo.</p>
    </aside>

    <article class="legal-doc">
      <?php foreach ($current['sections'] as $sec): ?>
        <?php $anchor = 's' . preg_replace('/\D/', '', explode('.', $sec[0])[0]); ?>
        <section id="<?= e($anchor) ?>">
          <h2><?= e($sec[0]) ?></h2>
          <?php foreach ($sec[1] as $para): ?><p><?= e($para) ?></p><?php endforeach; ?>
        </section>
      <?php endforeach; ?>

      <?php if ($user && ($needsAcceptance || (($_GET['accept'] ?? '') === '1'))): ?>
        <div class="card legal-accept">
          <div class="card-head"><h3>Acceptance</h3><span class="label-tag">v<?= e(TERMS_VERSION) ?> · <?= e(strtoupper($user['username'])) ?></span></div>
          <div class="card-body">
            <?php if ($needsAcceptance): ?>
              <p>Your account has not accepted version <?= e(TERMS_VERSION) ?> of these documents. Access to business records is blocked until it is accepted.</p>
            <?php endif; ?>
            <form method="post" action="<?= e(BASE_URL) ?>/legal.php?doc=<?= e($doc) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="accept">
              <div class="field" style="flex-direction:row;align-items:flex-start;gap:8px">
                <input type="checkbox" id="agree" name="agree" value="1" required style="width:auto;margin-top:5px">
                <label for="agree" style="font-weight:400">
                  I have read and accept the
                  <a href="<?= e(BASE_URL) ?>/legal.php?doc=terms">Terms of Service</a> and
                  <a href="<?= e(BASE_URL) ?>/legal.php?doc=privacy">Privacy Policy</a> for <?= e(APP_NAME) ?>.
                </label>
              </div>
              <button class="btn btn-primary" type="submit">Accept and continue</button>
            </form>
          </div>
        </div>
      <?php elseif ($user): ?>
        <div class="alert alert-success">
          Accepted by <?= e($user['full_name']) ?> on <?= e(date('j F Y', strtotime($user['terms_accepted_at'] ?? 'now'))) ?> · version <?= e($user['terms_version'] ?? TERMS_VERSION) ?>.
        </div>
      <?php else: ?>
        <div class="card legal-accept">
          <div class="card-body">
            <p>These documents are accepted at installation, and again by each user on first sign-in. Sign in to accept them against your account.</p>
            <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/login.php">Sign in</a>
            <a class="btn btn-ghost" href="<?= e(BASE_URL) ?>/legal.php?doc=<?= e($other) ?>">Read the <?= e($docs[$other]['label']) ?></a>
          </div>
        </div>
      <?php endif; ?>
    </article>
  </div>

  <footer class="page-foot">
    <span><?= e(APP_NAME) ?> · <?= e(APP_LEGAL_NAME) ?> · Lusaka, Zambia</span>
    <span class="mono">TERMS v<?= e(TERMS_VERSION) ?> · <?= e($effective) ?></span>
  </footer>
</div>
</body>
</html>
