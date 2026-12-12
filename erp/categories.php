<?php
require_once __DIR__ . '/lib/posting.php';
require_role([]);

require_login();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $parent = (int) ($_POST['parent_id'] ?? 0) ?: null;
        if ($name === '') {
            $errors[] = 'Name is required.';
        } elseif ($id) {
            qx('UPDATE categories SET name = ?, parent_id = ? WHERE id = ?', [$name, $parent, $id]);
            flash('success', 'Category updated.');
        } else {
            qx('INSERT INTO categories (name, parent_id) VALUES (?, ?)', [$name, $parent]);
            flash('success', 'Category added.');
        }
        redirect(BASE_URL . '/categories.php');
    }
    if ($action === 'delete' && $id) {
        $used = (int) (qv('SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]) ?? 0);
        if ($used > 0) {
            flash('error', 'Category still has products — reassign them first.');
        } else {
            qx('DELETE FROM categories WHERE id = ?', [$id]);
            flash('success', 'Category deleted.');
        }
        redirect(BASE_URL . '/categories.php');
    }
}

$editId = (int) ($_GET['edit'] ?? 0);
$edit = $editId ? qr('SELECT * FROM categories WHERE id = ?', [$editId]) : null;
$rows = qa('SELECT c.*, (SELECT COUNT(*) FROM products WHERE category_id = c.id) AS prod_count,
            (SELECT COUNT(*) FROM categories WHERE parent_id = c.id) AS child_count
            FROM categories c ORDER BY c.name');

page_header('Categories', 'categories',
    '<a class="btn btn-ghost" href="' . BASE_URL . '/products.php">Products</a>',
    'Product grouping');
?>
<div class="cols-3-1">
  <div class="card">
    <div class="card-head"><h3>All categories</h3><span class="label-tag"><?= count($rows) ?> total</span></div>
    <div class="card-body tight">
      <div class="table-wrap"><table class="grid">
        <thead><tr><th>Name</th><th>Parent</th><th class="num">Products</th><th class="num">Subcategories</th><th></th></tr></thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="5"><div class="empty"><p>No categories yet.</p></div></td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr<?= $edit && (int) $edit['id'] === (int) $r['id'] ? ' style="background:#EDF3FA"' : '' ?>>
            <td><strong><?= e($r['name']) ?></strong></td>
            <td><?= e($r['parent_id'] ? (qa('SELECT name FROM categories WHERE id = ?', [$r['parent_id']])[0]['name'] ?? '—') : '—') ?></td>
            <td class="num"><?= (int) $r['prod_count'] ?></td>
            <td class="num"><?= (int) $r['child_count'] ?></td>
            <td class="num" style="white-space:nowrap">
              <a class="btn btn-ghost btn-sm" href="?edit=<?= (int) $r['id'] ?>">Edit</a>
              <form method="post" action="<?= BASE_URL ?>/categories.php" data-confirm="Delete category <?= e($r['name']) ?>?" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-danger btn-sm" type="submit">Del</button>
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h3><?= $edit ? 'Edit' : 'Add' ?> category</h3></div>
    <div class="card-body">
      <?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
      <form method="post" action="<?= BASE_URL ?>/categories.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="field" style="margin-bottom:12px">
          <label for="name">Name <span class="req">*</span></label>
          <input type="text" id="name" name="name" value="<?= e($edit['name'] ?? '') ?>" required>
        </div>
        <div class="field" style="margin-bottom:16px">
          <label for="parent_id">Parent category</label>
          <select id="parent_id" name="parent_id">
            <option value="0">— none (top level) —</option>
            <?php foreach ($rows as $r): if ($edit && (int) $r['id'] === (int) $edit['id']) continue; ?>
              <option value="<?= (int) $r['id'] ?>" <?= (int) ($edit['parent_id'] ?? 0) === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn-primary" type="submit"><?= $edit ? 'Save' : 'Add category' ?></button>
        <?php if ($edit): ?><a class="btn btn-ghost" href="<?= BASE_URL ?>/categories.php">Cancel</a><?php endif; ?>
      </form>
    </div>
  </div>
</div>
<?php page_footer(); ?>
