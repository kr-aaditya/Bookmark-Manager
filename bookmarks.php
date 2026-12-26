<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/xml.php';

require __DIR__ . '/storage.php';

define('MAX_DISPLAY_PER_CATEGORY', 1000); // Prevent UI lag

// --- Helpers ---
function fetch_title($url) {
    if (!filter_var($url, FILTER_VALIDATE_URL)) return '';
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => 1,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_USERAGENT => 'BookmarkManager/2.2',
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);
    if (!$html) return '';

    $charset = 'UTF-8';
    if (preg_match('/<meta[^>]*charset=([^>"\s\/]+)/i', $html, $matches)) {
        $charset = trim($matches[1], '"\' ');
    }
    if (strcasecmp($charset, 'utf-8') !== 0 && function_exists('mb_convert_encoding')) {
        $html = @mb_convert_encoding($html, 'UTF-8', $charset);
    }
    if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $matches)) {
        $title = trim($matches[1]);
        $title = mb_convert_encoding($title, 'UTF-8', 'UTF-8');
        $title = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $title);
        return html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return '';
}

// --- Load index ---
$index = load_index();
$category_names = $index['order'] ?? [];

if (isset($_GET['export'])) {
    header('Content-Type: application/xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="bookmarks.xml"');
    echo export_xml($category_names);
    exit;
}
if ($post && isset($_POST['import'])) {
    try {
        $file = $_FILES['backup'] ?? [];
        if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || $file['size'] > 10485760) {
            throw new InvalidArgumentException('Upload failed. Check your file and PHP upload limit.');
        }
        import_backup(file_get_contents($file['tmp_name']), $index);
        $_SESSION['notice'] = 'Import complete. Existing URLs and matching notes were skipped.';
    } catch (InvalidArgumentException | RuntimeException $e) {
        $_SESSION['notice'] = $e->getMessage();
    }
    header('Location: bookmarks.php', true, 303);
    exit;
}
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);

// --- Handle POST actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- Handle deletions ---
    if (isset($_POST['delete_category'])) {
        $cat = $_POST['delete_category'];
        if (in_array($cat, $category_names)) {
            delete_category($cat);
            $index['order'] = array_values(array_diff($index['order'], [$cat]));
            save_index($index);
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // Reorder categories
    if (isset($_POST['category_order'])) {
        $order = json_decode($_POST['category_order'], true);
        if (is_array($order) && array_values($order) === $order &&
            count($order) === count($category_names) && !array_diff($category_names, $order) &&
            count(array_filter($order, 'is_string')) === count($order)) {
            $index['order'] = $order;
            save_index($index);
        }
        exit;
    }

    // Update bookmark
    if (($_POST['action'] ?? '') === 'update') {
        $cat = trim($_POST['category'] ?? '');
        $idx = filter_var($_POST['index'] ?? '', FILTER_VALIDATE_INT);
        if ($cat === '' || $idx === false || !in_array($cat, $category_names)) {
            die("Invalid category or index.");
        }

        $bookmarks = load_category($cat);
        if (!isset($bookmarks[$idx])) {
            die("Bookmark not found.");
        }

        $url = trim($_POST['url'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $comment = trim($_POST['comment'] ?? '');

        // Delete if all empty
        if ($url === '' && $title === '' && $comment === '') {
            array_splice($bookmarks, $idx, 1);
        } else {
            if ($url === '') $title = ''; // enforce: no title without URL
            $bookmarks[$idx] = ['url' => $url, 'title' => $title, 'comment' => $comment];
        }

        save_category($cat, $bookmarks);
        // Redirect to self to show updated data
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // Add new bookmarks
    $input = $_POST['urls'] ?? '';
    $lines = array_slice(array_map('trim', explode("\n", $input)), 0, 200);
    $category = $_POST['category'] ?? '';
    $new_category = trim($_POST['new_category'] ?? '');

    if ($new_category !== '') {
        $category = $new_category;
        if (mb_strlen($category) > 255) die("Category name is too long (255 characters maximum).");
        if (!in_array($category, $category_names)) {
            $category_names[] = $category;
            $index['order'] = $category_names;
            save_index($index);
        }
    }
    if ($category === '') die("Category required.");

    $bookmarks = load_category($category);
    $existing_urls = array_flip(array_column($bookmarks, 'url'));
    $entries = [];
    $last_entry = null;

    foreach ($lines as $line) {
        if ($line === '') continue;
        if (preg_match('#^https?://#i', $line)) {
            if (!isset($existing_urls[$line])) {
                // Only the owner may initiate server-side URL requests in their own library.
                $title = $admin && (int)$libraryUser['id'] === 1 ? fetch_title($line) : '';
                $entries[] = ['url' => $line, 'title' => $title, 'comment' => ''];
                $existing_urls[$line] = true;
                $last_entry = &$entries[count($entries) - 1];
            } else {
                unset($last_entry);
                $last_entry = null;
            }
        } elseif ($last_entry !== null) {
            $last_entry['comment'] .= ($last_entry['comment'] ? "\n" : "") . $line;
        } else {
            $entries[] = ['url' => '', 'title' => '', 'comment' => $line];
        }
    }

    foreach ($entries as $entry) {
        if ($entry['url'] || $entry['comment']) {
            $bookmarks[] = $entry;
        }
    }

    save_category($category, $bookmarks);
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// --- Compute stats and prepare existing URLs for JavaScript ---
$total = 0;
$category_counts = [];
$all_existing_urls = [];

foreach ($category_names as $cat) {
    $bookmarks = load_category($cat);
    $count = count($bookmarks);
    $category_counts[$cat] = $count;
    $total += $count;

    // Collect all URLs with their categories
    foreach ($bookmarks as $bookmark) {
        if (!empty($bookmark['url'])) {
            $all_existing_urls[$bookmark['url']] = [
                'category' => $cat,
                'title' => $bookmark['title'] ?? ''
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pro Bookmark Manager</title>
  <?php require __DIR__ . '/theme.php'; ?>
  <script async onload="window.enableSorting?.()" src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
</head>
<body>
<header>
  <div class="wrap bar">
    <?= brand() ?>
    <nav aria-label="Library tools">
      <?php if ($admin): ?><a class="button" href="admin.php">Admin</a><?php endif; ?>
      <button type="button" onclick="document.getElementById('importDialog').showModal()"><?= icon('upload') ?> Import XML</button>
      <a class="button" href="?export=xml"><?= icon('download') ?> Export XML</a>
      <?= theme_button() ?>
      <form method="post">
        <?php csrf_field(); ?>
        <button name="logout"><?= icon('exit') ?> Sign out</button>
      </form>
    </nav>
  </div>
</header>
<dialog id="importDialog" aria-labelledby="importTitle">
  <h2 id="importTitle">Import XML</h2>
  <p>Merge a Bookmark Manager export or an XBEL bookmark file. Existing URLs and matching notes in each category will be skipped.</p>
  <form method="post" enctype="multipart/form-data">
    <?php csrf_field(); ?>
    <input type="file" name="backup" aria-label="XML backup" required>
    <div class="actions">
      <button type="button" onclick="this.closest('dialog').close()">Cancel</button>
      <button class="primary" name="import">Import XML</button>
    </div>
  </form>
</dialog>
<main class="wrap">
  <?php if (isset($_SESSION['code'])): ?>
    <div class="notice" role="status">
      <strong>Save your recovery code now</strong>
      <code><?= h($_SESSION['code']) ?></code>
      This code appears once. Store it privately to reset your password.
    </div>
    <?php unset($_SESSION['code']); ?>
  <?php endif; ?>
  <?php if ($admin && (int)$libraryUser['id'] !== 1): ?>
    <div class="notice admin-banner">
      <strong>Administrator · Changes affect <?= h($libraryUser['name']) ?>’s library in all tabs.</strong>
      <form method="post" action="admin.php">
        <?php csrf_field(); ?>
        <input type="hidden" name="target" value="1">
        <button class="primary" name="operation" value="manage">Return to my library</button>
      </form>
    </div>
  <?php endif; ?>
  <?php if ($notice): ?><p role="status" class="notice"><?= htmlspecialchars($notice) ?></p><?php endif; ?>
  <div class="intro">
    <div>
      <h1><?= $libraryUser['id'] === $user['id'] ? 'My library' : h($libraryUser['name']) . '’s library' ?></h1>
      <small><?= h($user['name']) ?><?= $admin ? ' · Administrator' : '' ?></small>
      <p><?= $total ?> saved <?= $total === 1 ? 'item' : 'items' ?> · <?= count($category_names) ?> <?= count($category_names) === 1 ? 'category' : 'categories' ?></p>
    </div>
    <a class="button primary mobile" href="#urlsInput"><?= icon('plus') ?> Add</a>
  </div>
  <div class="workspace">
  <section aria-label="Bookmark library">
    <div class="search-box">
      <?= icon('search') ?>
      <input type="search" id="searchInput" aria-label="Search bookmarks" placeholder="Search bookmarks, notes or categories">
    </div>
    <div class="section-heading">
      <h2>Categories</h2>
      <button id="expand" type="button">Expand all</button>
    </div>
    <p id="emptySearch" role="status" hidden>No matches. Try a different search.</p>
    <?php if (!$category_names): ?><p class="empty">Save your first bookmark in a new category to get started.</p><?php endif; ?>
    <!-- Categories -->
    <div id="categoriesSortable">
      <?php foreach ($category_names as $cat): ?>
        <?php
        $links = load_category($cat);
        $display_links = array_slice($links, 0, MAX_DISPLAY_PER_CATEGORY);
        $is_truncated = count($links) > MAX_DISPLAY_PER_CATEGORY;
        ?>
        <div class="card-category" data-category="<?= htmlspecialchars($cat) ?>">
          <div class="category-header">
            <span class="grip" title="Drag to reorder" aria-hidden="true"></span>
            <button class="category-toggle" aria-expanded="false" onclick="toggleCategory(this)">
              <span class="tile"><?= icon('folder') ?></span>
              <span class="category-name"><?= htmlspecialchars($cat) ?></span>
              <span class="stats"><?= count($links) ?></span>
              <?= icon('down') ?>
            </button>
            <form method="post" onsubmit="return confirm('Delete this category and all its bookmarks?')">
              <?php csrf_field(); ?>
              <button class="btn btn-sm btn-outline-danger" name="delete_category" value="<?= htmlspecialchars($cat) ?>" aria-label="Delete category">
                <?= icon('trash') ?>
              </button>
            </form>
          </div>
          <div class="bookmarks-container" style="display:none;">
            <?php if ($is_truncated): ?>
              <div class="too-many">

                Showing first <?= MAX_DISPLAY_PER_CATEGORY ?> of <?= count($links) ?> bookmarks.
              </div>
            <?php endif; ?>

            <?php foreach ($display_links as $idx => $entry): ?>
              <div class="bookmark-item p-2 border-bottom">
        <!-- Display View -->
        <div class="display-view">
          <?php if (!empty($entry['url'])): ?>
            <?php
            // Ensure URL has protocol (some pasted URLs omit it)
            $url = $entry['url'];
            if (!preg_match('#^https?://#i', $url)) {
              $url = 'https://' . ltrim($url, '/');
            }
            ?>
            <div class="fw-bold">
              <?php if ($entry['title'] !== ''): ?>
                <?= htmlspecialchars($entry['title']) ?>
              <?php else: ?>
                <span class="text-muted"><?= htmlspecialchars(parse_url($url, PHP_URL_HOST) ?: $url) ?></span>
              <?php endif; ?>
            </div>
            <a href="<?= htmlspecialchars($url) ?>"
               target="_blank"
               rel="noopener noreferrer"
               class="text-primary small text-decoration-underline d-block mt-1"
               style="word-break: break-all;">
              <?= htmlspecialchars($entry['url']) ?>
            </a>
            <?php if (!empty($entry['comment'])): ?>
              <div class="comment-box mt-2"><?= nl2br(htmlspecialchars($entry['comment'])) ?></div>
            <?php endif; ?>
          <?php else: ?>
            <!-- Comment-only entry -->
            <div class="comment-box"><?= nl2br(htmlspecialchars($entry['comment'])) ?></div>
          <?php endif; ?>
        <div class="actions">
          <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleEdit(this)">
            Edit
          </button>
          <button type="button" class="btn btn-sm btn-outline-danger ms-1" aria-label="Delete entry"
            onclick="if(confirm('Delete this entry?')) { const form = this.closest('.bookmark-item').querySelector('.edit-form'); for (const key of ['url','title','comment']) form.elements[key].value=''; form.submit(); }">
            <?= icon('trash') ?>
          </button>
        </div>
        </div>

                <!-- Edit Form -->
                <form class="edit-form mt-2 hidden" method="POST">
                  <?php csrf_field(); ?>
                  <input type="hidden" name="action" value="update">
                  <input type="hidden" name="category" value="<?= htmlspecialchars($cat) ?>">
                  <input type="hidden" name="index" value="<?= (int)$idx ?>">
                  <div class="mb-2">
                    <input type="text" name="title" class="form-control form-control-sm mb-1"
                           aria-label="Title" placeholder="Title (optional)"
                           value="<?= htmlspecialchars($entry['title']) ?>">
                    <input type="text" name="url" class="form-control form-control-sm mb-1"
                           aria-label="URL" placeholder="URL"
                           value="<?= htmlspecialchars($entry['url']) ?>">
                    <textarea name="comment" class="form-control form-control-sm" rows="2"
                              aria-label="Comment" placeholder="Comment (optional)"><?= htmlspecialchars($entry['comment']) ?></textarea>
                  </div>
                  <button type="submit" class="btn btn-success btn-sm">Save Changes</button>
                  <button type="button" class="btn btn-secondary btn-sm ms-1" onclick="toggleEdit(this)">
                    Cancel
                  </button>
                </form>
              </div>
            <?php endforeach; ?>

            <?php if (empty($display_links)): ?>
              <div class="empty">No bookmarks</div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <aside class="composer">
    <h2><span class="tile"><?= icon('plus') ?></span> Add bookmarks</h2>
    <form method="post" id="bookmarkForm">
      <?php csrf_field(); ?>
      <label for="urlsInput">Links or notes</label>
      <textarea name="urls" id="urlsInput" rows="5" required placeholder="Paste links here, one per line"></textarea>
      <small>Write a comment on the line below a link.</small>
      <div id="urlPreview" class="url-preview" style="display:none">
        <div class="preview-header">
          <strong>Preview <span id="selectionCount"></span></strong>
          <button type="button" id="remove" onclick="removeSelectedLines()" disabled>Remove selected</button>
        </div>
        <div class="preview-content" id="previewContent"></div>
      </div>
      <label for="categorySelect">Category</label>
      <select name="category" id="categorySelect">
        <option value="">Choose a category</option>
        <?php foreach ($category_names as $cat): ?>
          <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
        <?php endforeach; ?>
      </select>
      <label for="newCategory">Or create a category</label>
      <input id="newCategory" name="new_category" placeholder="New category name">
      <button class="primary" type="submit"><?= icon('mark') ?> Save bookmarks</button>
    </form>
  </aside>
  </div>
</main>
  <script>
    // Pass PHP data to JavaScript
    const existingUrls = <?= json_encode($all_existing_urls, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    let selectedIndices = new Set(); // Track selected line indices

    // Toggle category visibility
    const expand = document.getElementById('expand');
    const cards = [...document.querySelectorAll('.card-category')];
    function setExpanded(card, open) {
      card.querySelector('.category-toggle').setAttribute('aria-expanded', String(open));
      card.querySelector('.bookmarks-container').style.display = open ? 'block' : 'none';
    }
    function updateExpand() {
      const visible = cards.filter(card => !card.hidden);
      expand.hidden = !visible.length;
      expand.textContent = visible.every(card => card.querySelector('[aria-expanded=true]')) ? 'Collapse all' : 'Expand all';
    }
    function toggleCategory(button) {
      setExpanded(button.closest('.card-category'), button.getAttribute('aria-expanded') !== 'true');
      updateExpand();
    }
    expand.onclick = () => {
      cards.filter(card => !card.hidden).forEach(card => setExpanded(card, expand.textContent === 'Expand all'));
      updateExpand();
    };
    updateExpand();

    // Toggle edit mode
    function toggleEdit(button) {
      const item = button.closest('.bookmark-item');
      const display = item.querySelector('.display-view');
      const form = item.querySelector('.edit-form');
      if (display.classList.contains('hidden')) {
        display.classList.remove('hidden');
        form.classList.add('hidden');
      } else {
        display.classList.add('hidden');
        form.classList.remove('hidden');
      }
    }

    // Toggle line selection (simple click = select/deselect)
    function toggleLineSelection(index) {
      if (selectedIndices.has(index)) {
        selectedIndices.delete(index);
      } else {
        selectedIndices.add(index);
      }
      updateSelectionDisplay();
    }

    // Update visual selection and counter
    function updateSelectionDisplay() {
      const previewLines = document.querySelectorAll('.preview-line');
      previewLines.forEach((line, index) => {
        if (selectedIndices.has(index)) {
          line.classList.add('selected');
        } else {
          line.classList.remove('selected');
        }
      });

      document.getElementById('remove').disabled = !selectedIndices.size;
      previewLines.forEach((line, i) => line.setAttribute('aria-pressed', String(selectedIndices.has(i))));
      const countSpan = document.getElementById('selectionCount');
      if (selectedIndices.size > 0) {
        countSpan.textContent = `(${selectedIndices.size} selected)`;
      } else {
        countSpan.textContent = '';
      }
    }

    // Remove selected lines - NO PAGE RELOAD, just update textarea
    function removeSelectedLines() {
      if (selectedIndices.size === 0) return;

      // Get current textarea value
      const textarea = document.getElementById('urlsInput');
      const lines = textarea.value.split('\n');

      // Create new array without selected lines (filter by index)
      const newLines = lines.filter((_, index) => !selectedIndices.has(index));

      // Update textarea with remaining lines
      textarea.value = newLines.join('\n');

      // Clear selection
      selectedIndices.clear();

      // Force preview to update by triggering input event
      const event = new Event('input', {
        bubbles: true,
        cancelable: true,
      });
      textarea.dispatchEvent(event);
    }

    // URL Preview with click-to-select
    document.getElementById('urlsInput').addEventListener('input', function(e) {
      const text = e.target.value;
      const lines = text.split('\n');
      const preview = document.getElementById('urlPreview');
      const previewContent = document.getElementById('previewContent');

      // Reset selection when input changes
      selectedIndices.clear();

      // Check if there's any non-empty content
      const hasContent = lines.some(line => line.trim() !== '');

      if (!hasContent) {
        preview.style.display = 'none';
        return;
      }

      preview.style.display = 'block';
      let html = '';
      let lastWasUrl = false;

      lines.forEach((line, index) => {
        const trimmedLine = line.trim();
        const isEmpty = trimmedLine === '';
        const isUrl = /^https?:\/\//i.test(trimmedLine);

        let statusClass = '';
        let typeLabel = '';
        let categoryInfo = '';

        if (!isEmpty) {
          if (isUrl) {
            if (existingUrls[trimmedLine]) {
              statusClass = 'duplicate-url';
              typeLabel = 'DUPLICATE URL';
              categoryInfo = `<span class="preview-category-badge">in: ${escapeHtml(existingUrls[trimmedLine].category)}</span>`;
            } else {
              statusClass = 'new-url';
              typeLabel = 'NEW URL';
            }
          } else {
            if (lastWasUrl) {
              statusClass = 'comment-text';
              typeLabel = 'COMMENT';
            } else {
              statusClass = 'standalone-text';
              typeLabel = 'NOTE';
            }
          }
        } else {
          statusClass = 'standalone-text';
          typeLabel = 'EMPTY';
        }

        html += `<button type="button" class="preview-line ${statusClass}" onclick="toggleLineSelection(${index})">`;

        html += `<div class="preview-content-wrapper">`;
        html += `<div class="preview-line-content">${escapeHtml(line || '(empty)')}</div>`;
        html += `<div class="preview-status-row">`;
        html += `<span class="preview-status-badge">${typeLabel}</span>`;
        html += categoryInfo;
        html += `</div>`;
        html += `</div>`;
        html += `</button>`;

        lastWasUrl = isUrl && !existingUrls[trimmedLine];
      });

      previewContent.innerHTML = html;
      updateSelectionDisplay();
    });

    function escapeHtml(unsafe) {
      return unsafe
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
    }

    const urls = document.getElementById('urlsInput');
    const category = document.getElementById('categorySelect');
    const newCategory = document.getElementById('newCategory');
    function validateForm() {
      urls.setCustomValidity(!urls.value.trim() ? 'Enter a link or note.' :
        urls.value.split('\n').length > 200 ? 'Save up to 200 lines at once.' : '');
      newCategory.setCustomValidity(category.value || newCategory.value.trim() ? '' : 'Choose a category or enter a name.');
    }
    category.onchange = () => {
      if (category.value) newCategory.value = '';
      validateForm();
    };
    newCategory.oninput = () => {
      if (newCategory.value.trim()) category.value = '';
      validateForm();
    };
    urls.addEventListener('input', validateForm);
    validateForm();

    const search = document.getElementById('searchInput');
    function filterLibrary() {
      const term = search.value.trim().toLowerCase();
      cards.forEach(card => {
        const categoryMatch = card.dataset.category.toLowerCase().includes(term);
        let matched = categoryMatch;
        card.querySelectorAll('.bookmark-item').forEach(item => {
          const text = [...item.querySelectorAll('.fw-bold, a, .comment-box')].map(node => node.textContent).join(' ');
          item.hidden = !categoryMatch && !text.toLowerCase().includes(term);
          if (!item.hidden) matched = true;
        });
        card.hidden = !matched;
        if (term) {
          if (!card.dataset.previous) card.dataset.previous = card.querySelector('.category-toggle').getAttribute('aria-expanded');
          setExpanded(card, matched);
        } else if (card.dataset.previous) {
          setExpanded(card, card.dataset.previous === 'true');
          delete card.dataset.previous;
        }
      });
      document.getElementById('emptySearch').hidden = !term || cards.some(card => !card.hidden);
      updateExpand();
    }
    search.addEventListener('input', filterLibrary);
    window.addEventListener('pageshow', () => { filterLibrary(); validateForm(); });

    // Sortable categories
    function enableSorting() {
      if (!window.Sortable || !document.getElementById('categoriesSortable') ||
          document.body.classList.contains('sortable')) return;
      document.body.classList.add('sortable');
      Sortable.create(document.getElementById('categoriesSortable'), {
        animation: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 150,
        handle: '.grip',
        async onEnd() {
          const order = [...document.querySelectorAll('.card-category')].map(card => card.dataset.category);
          try {
            const response = await fetch('bookmarks.php', {
              method: 'POST',
              body: new URLSearchParams({csrf: '<?= $_SESSION['csrf'] ?>', category_order: JSON.stringify(order)})
            });
            if (!response.ok) throw new Error();
          } catch {
            alert('Could not save category order. Reload the page and try again.');
          }
        }
      });
    }
    enableSorting();

    // Initial preview
    window.addEventListener('load', function() {
      const urlsInput = document.getElementById('urlsInput');
      if (urlsInput.value.trim()) {
        urlsInput.dispatchEvent(new Event('input'));
      }
    });
  </script>
</body>
</html>