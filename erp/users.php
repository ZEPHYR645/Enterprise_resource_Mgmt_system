<?php
require_once __DIR__ . '/lib/forms.php';
require_role(['admin']); // admin-only

$admin = require_role(['admin']);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'save') {
        $d = [
            'username' => strtolower(trim($_POST['username'] ?? '')),
            'full_name' => trim($_POST['full_name'] ?? ''),
            'email' => trim($_POST['email'] ?? '') ?: null,
            'role' => in_array($_POST['role'] ?? '', ['admin', 'manager', 'staff'], true) ? $_POST['role'] : 'staff',
            'active' => isset($_POST['active']) ? 1 : 0,
        ];
        $pass = (string) ($_POST['password'] ?? '');

        if ($d['username'] === '' || !preg_match('/^[a-z0-9_.-]{3,50}$/', $d['username'])) $errors[] = 'Username: 3–50 chars, letters/digits/._- only.';
        if ($d['full_name'] === '') $errors[] = 'Full name is required.';
        if (!$id && strlen($pass) < 6) $errors[] = 'Password must be at least 6 characters.';
        if ($pass !== '' && strlen($pass) < 6) $errors[] = 'Password must be at least 6 characters.';
        $dupe = qr('SELECT id FROM users WHERE username = ?' . ($id ? ' AND id <> ' . $id : ''), [$d['username']]);
        if ($dupe) $errors[] = 'Username is taken.';

        // Do not allow locking out the last active admin.
        if ($id && ((int) qr('SELECT active FROM users WHERE id = ?', [$id])['active'] === 1) && (!$d['active'] || $d['role'] !== 'admin')) {
            $adminCount = (int) (qv('SELECT COUNT(*) FROM users WHERE role = "admin" AND active = 1') ?? 0);
            if ($adminCount <= 1 && (int) $admin['id'] === $id) $errors[] = 'You are the last active admin — promote another admin first.';
        }

        if (!$errors) {
            if ($id) {
                qx('UPDATE users SET username=?, full_name=?, email=?, role=?, active=? WHERE id=?',
                    [$d['username'], $d['full_name'], $d['email'], $d['role'], $d['active'], $id]);
                if ($pass !== '') qx('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
                audit('user.update', $d['username']);
                flash('success', 'User updated.');
            } else {
                qx('INSERT INTO users (username, password_hash, full_name, email, role, active) VALUES (?,?,?,?,?,?)',
                    [$d['username'], password_hash($pass, PASSWORD_DEFAULT), $d['full_name'], $d['email'], $d['role'], $d['active']]);
                audit('user.create', $d['username']);
                flash('success', 'User created.');
            }
            redirect(BASE_URL . '/users.php');
        }
    }

    if ($action === 'terms_reset' && $id) {
        qx('UPDATE users SET terms_accepted_at = NULL, terms_version = NULL WHERE id = ?', [$id]);
        audit('user.terms_reset', 'Terms acceptance cleared for user #' . $id);
        flash('success', 'Terms acceptance cleared — that user must accept again at next sign-in.');
        redirect(BASE_URL . '/users.php');
    }
}

$editId = (int) ($_GET['edit'] ?? 0);
$edit = $editId ? qr('SELECT * FROM users WHERE id = ?', [$editId]) : null;
$rows = qa('SELECT u.*,
    (SELECT COUNT(*) FROM audit_log WHERE user_id = u.id) AS activity
    FROM users u ORDER BY u.username');

page_header('Users', 'users',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/settings.php">Settings</a>',
    'Accounts and roles · staff sees operations, manager adds finance, admin sees everything');
?>
<div class="cols-3-1">
  <div class="card">
    <div class="card-head"><h3>All users</h3><span class="label-tag"><?= count($rows) ?> accounts</span></div>
    <div class="card-body tight">
      <div class="table-wrap"><table class="grid">
        <thead><tr><th>Username</th><th>Name</th><th>Role</th><th class="num">Actions logged</th><th>Status</th><th>Terms</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr<?= $edit && (int) $edit['id'] === (int) $r['id'] ? ' style="background:#EDF3FA"' : '' ?>>
            <td class="mono"><?= e($r['username']) ?></td>
            <td><?= e($r['full_name']) ?><br><span style="color:var(--muted);font-size:.78rem"><?= e($r['email'] ?? '') ?></span></td>
            <td><span class="badge <?= $r['role'] === 'admin' ? 'info' : ($r['role'] === 'manager' ? 'ok' : '') ?>"><?= e($r['role']) ?></span></td>
            <td class="num"><?= (int) $r['activity'] ?></td>
            <td><?= $r['active'] ? '<span class="badge ok">active</span>' : '<span class="badge">disabled</span>' ?></td>
            <td style="font-size:.78rem">
              <?php if (!empty($r['terms_accepted_at']) && ($r['terms_version'] ?? '') === TERMS_VERSION): ?>
                <span class="badge ok">v<?= e($r['terms_version']) ?></span>
              <?php elseif (!empty($r['terms_accepted_at'])): ?>
                <span class="badge warn">v<?= e($r['terms_version'] ?? '?') ?> — outdated</span>
              <?php else: ?>
                <span class="badge warn">pending</span>
              <?php endif; ?>
            </td>
            <td class="num"><a class="btn btn-ghost btn-sm" href="?edit=<?= (int) $r['id'] ?>">Edit</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3><?= $edit ? 'Edit user' : 'New user' ?></h3></div>
    <div class="card-body">
      <?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
      <form method="post" action="<?= BASE_URL ?>/users.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="field" style="margin-bottom:12px">
          <label for="username">Username <span class="req">*</span></label>
          <input type="text" id="username" name="username" class="mono" value="<?= e($edit['username'] ?? '') ?>" required>
        </div>
        <div class="field" style="margin-bottom:12px">
          <label for="full_name">Full name <span class="req">*</span></label>
          <input type="text" id="full_name" name="full_name" value="<?= e($edit['full_name'] ?? '') ?>" required>
        </div>
        <div class="field" style="margin-bottom:12px">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?= e($edit['email'] ?? '') ?>">
        </div>
        <div class="field" style="margin-bottom:12px">
          <label for="role">Role</label>
          <select id="role" name="role">
            <?php foreach (['staff' => 'Staff — operations only', 'manager' => 'Manager — + finance & reports', 'admin' => 'Admin — full access'] as $v => $l): ?>
              <option value="<?= $v ?>" <?= ($edit['role'] ?? 'staff') === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="margin-bottom:12px">
          <label for="password">Password <?= $edit ? '<span style="color:var(--muted);font-weight:400">(leave blank to keep)</span>' : '<span class="req">*</span>' ?></label>
          <input type="password" id="password" name="password" autocomplete="new-password" <?= $edit ? '' : 'required' ?>>
        </div>
        <div class="field" style="flex-direction:row;align-items:center;gap:8px;margin-bottom:16px">
          <input type="checkbox" name="active" id="active" value="1" <?= ($edit['active'] ?? 1) ? 'checked' : '' ?> style="width:auto">
          <label for="active" style="font-weight:400">Active</label>
        </div>
        <button class="btn btn-primary" type="submit"><?= $edit ? 'Save user' : 'Create user' ?></button>
        <?php if ($edit): ?><a class="btn btn-ghost" href="<?= BASE_URL ?>/users.php">Cancel</a><?php endif; ?>
      </form>
      <?php if ($edit): ?>
        <form method="post" action="<?= BASE_URL ?>/users.php" style="margin-top:14px;border-top:1px solid var(--line);padding-top:12px"
              data-confirm="Clear this user's acceptance of the Terms of Service and Privacy Policy? They must accept again at next sign-in.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="terms_reset">
          <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
          <p style="color:var(--muted);font-size:.78rem;margin:0 0 8px">
            <?= !empty($edit['terms_accepted_at'])
                ? 'Accepted v' . e($edit['terms_version'] ?? '?') . ' on ' . e(date('j M Y', strtotime($edit['terms_accepted_at'])))
                : 'Has not accepted the current terms (v' . e(TERMS_VERSION) . ').' ?>
          </p>
          <button class="btn btn-ghost btn-sm" type="submit">Reset terms acceptance</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php page_footer(); ?>
