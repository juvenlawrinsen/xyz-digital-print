import { describe, it } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(__dirname, '../..');

function collectFiles(dir, ext) {
  const out = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      out.push(...collectFiles(full, ext));
    } else if (entry.isFile() && entry.name.endsWith(ext)) {
      out.push(full);
    }
  }
  return out;
}

describe('Frontend views, CSS & CSP/security invariants (AC-4, AC-9, AC-16)', () => {
  const phpFiles = [
    ...collectFiles(path.join(rootDir, 'includes'), '.php'),
    ...collectFiles(path.join(rootDir, 'views'), '.php'),
  ];
  const jsFiles = collectFiles(path.join(rootDir, 'assets/js'), '.js');
  const cssContent = fs.readFileSync(path.join(rootDir, 'assets/css/style.css'), 'utf8');

  it('includes all required includes and views templates', () => {
    const rels = phpFiles.map((f) => path.relative(rootDir, f)).sort();
    assert.deepEqual(rels, [
      'includes/admin_sidebar.php',
      'includes/footer.php',
      'includes/header.php',
      'views/admin/dashboard.php',
      'views/admin/detail_pesanan.php',
      'views/admin/produk.php',
      'views/home.php',
      'views/lacak.php',
      'views/login.php',
      'views/nota.php',
      'views/pesan.php',
      'views/pesanan_saya.php',
      'views/register.php',
    ]);
  });

  it('contains zero inline scripts, zero inline event handlers, and zero external CDNs', () => {
    for (const file of phpFiles) {
      const content = fs.readFileSync(file, 'utf8');
      const scriptTags = content.match(/<script\b[^>]*>/gi) ?? [];
      for (const tag of scriptTags) {
        assert.match(tag, /\bsrc=/i, `Inline <script> without src in ${file}`);
      }
      assert.doesNotMatch(content, /\son(?:click|change|submit|load|error|input)=/i, `Inline event handler in ${file}`);
      assert.doesNotMatch(content, /https?:\/\//i, `External URL found in ${file}`);
    }
  });

  it('includes csrfField() in every POST form across includes and views', () => {
    for (const file of phpFiles) {
      const content = fs.readFileSync(file, 'utf8');
      const postForms = content.match(/<form\b[^>]*method=["']post["'][^>]*>[\s\S]*?<\/form>/gi) ?? [];
      for (const formHtml of postForms) {
        assert.match(formHtml, /csrfField\(\)/, `Missing csrfField() in POST form inside ${file}`);
      }
    }
  });

  it('contains zero raw HTML insertion sinks in assets/js/', () => {
    assert.equal(jsFiles.length, 3);
    for (const file of jsFiles) {
      const content = fs.readFileSync(file, 'utf8');
      assert.doesNotMatch(content, /\.innerHTML\s*=/, `innerHTML found in ${file}`);
      assert.doesNotMatch(content, /\.outerHTML\s*=/, `outerHTML found in ${file}`);
      assert.doesNotMatch(content, /insertAdjacentHTML/, `insertAdjacentHTML found in ${file}`);
      assert.doesNotMatch(content, /document\.write/, `document.write found in ${file}`);
    }
  });

  it('enforces utilitarian CSS palette, tabular-nums, @media print, and zero AI-slop patterns', () => {
    assert.match(cssContent, /#F6F7F9/i);
    assert.match(cssContent, /#1B4D7E/i);
    assert.match(cssContent, /1140px/);
    assert.match(cssContent, /tabular-nums/);
    assert.match(cssContent, /@media print/);
    assert.doesNotMatch(cssContent, /linear-gradient|radial-gradient/i);
    assert.doesNotMatch(cssContent, /backdrop-filter/i);
    assert.doesNotMatch(cssContent, /@keyframes\s+bounce/i);
  });
});
