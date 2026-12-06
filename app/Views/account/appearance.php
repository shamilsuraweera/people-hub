<?php $title = 'Appearance';
$cur = fn($k) => $prefs[$k] ?? '';
// [key => [label, [value => label]]]; the empty value is the default and means "attribute absent".
$groups = [
  'theme'   => ['Theme', ['' => 'System', 'light' => 'Light', 'dark' => 'Dark']],
  'palette' => ['Palette', ['' => 'Slate', 'neutral' => 'Neutral', 'warm' => 'Warm', 'ocean' => 'Ocean', 'forest' => 'Forest', 'plum' => 'Plum']],
  'accent'  => ['Accent', ['' => 'Palette default', 'indigo' => 'Indigo', 'violet' => 'Violet', 'teal' => 'Teal', 'green' => 'Green', 'orange' => 'Orange', 'amber' => 'Amber', 'rose' => 'Rose']],
  'font'    => ['Body font', ['' => 'System', 'manrope' => 'Manrope', 'humanist' => 'Humanist', 'serif' => 'Serif', 'mono' => 'Mono']],
  'text'    => ['Text size', ['small' => 'Small', '' => 'Medium', 'large' => 'Large']],
  'density' => ['Density', ['compact' => 'Compact', '' => 'Comfortable', 'spacious' => 'Spacious']],
  'corners' => ['Corners', ['sharp' => 'Sharp', '' => 'Medium', 'soft' => 'Soft']],
  'icons'   => ['Menu icons', ['' => 'Outline', 'filled' => 'Filled']],
  'motion'  => ['Motion', ['' => 'Follow system', 'reduce' => 'Reduce']],
  'nav'     => ['Sidebar', ['' => 'Expanded', 'collapsed' => 'Collapsed']],
];
?>
<div class="page-head"><h1>Appearance</h1></div>
<div class="appearance">
  <form method="post" action="/account/appearance" class="cx-card panel stack" id="appearance-form" data-autosave><?= csrf_field() ?>
    <p class="muted">Changes apply as you click and follow you to any browser you sign in on.</p>
    <?php foreach ($groups as $key => [$label, $choices]): ?>
      <fieldset class="opt-group" data-pref="<?= e($key) ?>">
        <legend><?= e($label) ?></legend>
        <div class="opt-grid">
        <?php foreach ($choices as $val => $text): $id = "p-$key-" . ($val === '' ? 'default' : $val); ?>
          <label class="opt" for="<?= e($id) ?>" <?= $key === 'palette' ? 'data-palette="' . e($val === '' ? 'slate' : $val) . '"' : '' ?> <?= $key === 'accent' && $val !== '' ? 'data-accent="' . e($val) . '"' : '' ?>>
            <input type="radio" id="<?= e($id) ?>" name="<?= e($key) ?>" value="<?= e($val) ?>" <?= $cur($key) === $val ? 'checked' : '' ?>>
            <?php if ($key === 'palette'): ?><span class="chip" aria-hidden="true"><i></i><i></i><i></i></span><?php elseif ($key === 'accent'): ?><span class="dot-sw" aria-hidden="true"></span><?php endif; ?>
            <span><?= e($text) ?></span>
          </label>
        <?php endforeach; ?>
        </div>
      </fieldset>
    <?php endforeach; ?>
    <div class="actions"><button class="btn btn-primary" type="submit"><?= icon('checkmark') ?>Save</button>
      <button class="btn" type="submit" name="reset" value="1" formnovalidate>Reset to defaults</button>
      <span class="muted note-inline" id="save-state" role="status"></span></div>
  </form>

  <aside class="preview" aria-label="Preview">
    <div class="cx-card panel">
      <h2>Preview</h2>
      <p>Employees <span class="pill pill-success">Active</span> <span class="pill pill-warning">Probation</span></p>
      <div class="actions"><button class="btn btn-primary" type="button"><?= icon('add') ?>New</button><button class="btn" type="button">Cancel</button><button class="btn btn-danger" type="button">Delete</button></div>
      <label>Search<input placeholder="Name, ID or email…"></label>
      <div class="table-card cx-card"><table class="table"><thead><tr><th>ID</th><th>Name</th><th class="num">Salary</th></tr></thead>
        <tbody><tr><td>E001</td><td>Nimal Perera</td><td class="num">150,000.00</td></tr><tr><td>E002</td><td>Kasuni Fernando</td><td class="num">120,000.00</td></tr></tbody></table></div>
      <p class="muted">The quick brown fox jumps over the lazy dog. 0123456789</p>
    </div>
  </aside>
</div>
