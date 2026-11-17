# Cloudflare cho ndtify.com — chống bot cào (16/11/2026, làm từ phiên keb.com.vn)

Cách làm chung: repo keb.com.vn `docs/CLOUDFLARE.md`, `tools/cloudflare/`.

- Zone `a703f955320fec9b30aef211f388837f` (tài khoản Cloudflare Lithaco), NS monroe/oswald, Active 16/11 17:51. Host Namecheap `ssh ndtify`, docroot `~/public_html` (HTML tĩnh sinh bằng build.mjs; public_html còn chứa thư mục preview keb.com.vn/, lithaco.com/, lithaco.vn/ — đang public, ai biết link đều mở được).
- DNS: 8 bản ghi dịch vụ cPanel (cpanel, whm, webmail, webdisk, mail, ftp, cpcalendars, cpcontacts) Cloudflare quét ra để proxy → đã chuyển DNS-only. Mail = privateemail.com (MX DNS-only), giữ nguyên.
- Cài: SSL Full (strict) (cert SSL.com tới 19/3/2027), TLS ≥1.2, Always HTTPS, Brotli, Early Hints, Email Obfuscation, Hotlink, Browser cache theo header, Bot Fight Mode, AI bots block.
- WAF 4 luật: skip bot xác thực + seo-kiem; block bot SEO/AI theo tên; block /wp-login.php, /xmlrpc.php, /wp-admin, /wp-includes (site tĩnh không có WP); challenge không UA/threat>10 vào /work/ /services/ /apps/. Rate limit 40 req/10s vào work/services/apps.
- Host: khối chặn bot UA dán đầu `public_html/.htaccess` (sao lưu `~/cf-ndtify/htaccess.bak-*`), áp luôn cho thư mục preview.
- **ĐÃ KHOÁ đường vòng 17/11/2026 21:39 (VN)** bằng `~/cf-ndtify/khoa-mot-lan.sh` (khối `~/cf-ndtify/khoi-ndtify.txt`, header `X-Ndtify-Cf`, sao lưu `~/cf-ndtify/htaccess.bak-khoa-20261117-0939` giờ EST, log `~/cf-ndtify/khoa.log`); kiểm: gốc + Host 403, qua CF trang chủ/work/preview keb 200, Googlebot 200, Ahrefs 403 biên, loopback 200. Áp luôn cho thư mục preview. Trước đó chưa làm vì IP máy chủ chừa như vườn dâu (162.213.255.89/.90/.96/.102, 100.100.0.22, 10.99.63.64). Token `~/.config/cloudflare/lithaco.token` hết hạn 17/11 23:59.
- Log tháng 11 trước khi bật: 6,5k lượt, bot nhỏ (Ahrefs 87, GPTBot 49, Googlebot 77).
