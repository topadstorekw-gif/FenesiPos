#!/usr/bin/env bash
# تجهيز ملف التركيب للسيرفر: dist/fenesipos.zip
#   fenesipos-app/  ← ملفات Laravel (خارج المجلد العام، لا يمكن فتحها من المتصفح)
#   public_html/  ← ملفات المتجر + index.php + install.php
set -euo pipefail
cd "$(dirname "$0")"
rm -rf dist && mkdir -p dist/fenesipos-app dist/public_html

rsync -a ./ dist/fenesipos-app/ \
  --exclude dist --exclude public --exclude .env --exclude .git --exclude node_modules \
  --exclude tests --exclude 'storage/logs/*.log' --exclude 'storage/framework/sessions/*' \
  --exclude 'storage/framework/views/*.php' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/installed.lock' --exclude 'storage/app/backups/*' --exclude build.sh --exclude INSTALL.md --exclude phpunit.xml \
  --exclude package.json --exclude vite.config.js --exclude resources/css --exclude resources/js \
  --exclude docs --exclude /desktop --exclude CLAUDE.md --exclude cloudai.md --exclude README.md --exclude '*.png' --exclude .github --exclude .editorconfig --exclude .gitattributes --exclude .gitignore
rsync -a public/ dist/public_html/ --exclude 'uploads/*/'

# رقم إصدار لملفات CSS و JS حتى يحمّل المتصفح النسخة الجديدة بعد كل تحديث
VER=$(date +%Y%m%d%H%M)
sed -i -E "s#(href=\"css/[^\"]+\.css)\"#\1?v=$VER\"#g; s#(src=\"js/[^\"]+\.js)\"#\1?v=$VER\"#g" dist/public_html/*.html dist/fenesipos-app/resources/pages/*.html
echo "$VER" > dist/public_html/version.txt

# مكتبات الإنتاج فقط، بدون ملفات git
(cd dist/fenesipos-app && COMPOSER_NO_INTERACTION=1 composer install --no-dev --optimize-autoloader --no-scripts --quiet)
find dist/fenesipos-app/vendor -name .git -type d -prune -exec rm -rf {} +
# mPDF (فاتورة PDF): خطوطنا في resources/fonts، فلا حاجة لخطوط المكتبة (~90MB) ولا اختباراتها
rm -rf dist/fenesipos-app/vendor/mpdf/mpdf/ttfonts dist/fenesipos-app/vendor/mpdf/mpdf/tests dist/fenesipos-app/vendor/mpdf/mpdf/utils
rm -f dist/fenesipos-app/bootstrap/cache/*.php
# ملفات لا يحتاجها الموقع داخل المكتبات (توثيق، أمثلة، اختبارات، صور، أداة splitsh ~7MB) — تصغّر الملف وتسرّع الرفع
(cd dist/fenesipos-app/vendor && for d in */*/; do rm -rf "$d"docs "$d"doc "$d"examples "$d"tests "$d"test "$d".github "$d".phan "$d"art "$d"CHANGELOG.md "$d"UPGRADE*.md; done)
rm -f dist/fenesipos-app/vendor/laravel/framework/bin/splitsh-lite

cp INSTALL.md dist/
(cd dist && zip -qr fenesipos.zip INSTALL.md fenesipos-app public_html)
echo "✓ dist/fenesipos.zip ($(du -h dist/fenesipos.zip | cut -f1))"
