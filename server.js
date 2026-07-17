// Zero-dependency static file server for the PropVista project.
// Serves this folder so the website and admin dashboard run on the SAME origin
// (http://localhost:8080), which is required for them to share localStorage data
// (leads, projects, brochure PDFs). Opening the .html files directly via file://
// can work in some browsers, but is unreliable for localStorage sharing across
// the /website and /admin subfolders — use this server instead.
//
// Run with:   node server.js
// Then open:  http://localhost:8080/website/   (public site)
//             http://localhost:8080/admin/      (admin dashboard)

const http = require('http');
const fs = require('fs');
const path = require('path');

const PORT = 8080;
const ROOT = __dirname;

const MIME = {
  '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css',
  '.json': 'application/json', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.ico': 'image/x-icon',
};

http.createServer((req, res) => {
  let urlPath = decodeURIComponent(req.url.split('?')[0]);
  if (urlPath.endsWith('/')) urlPath += 'index.html';
  const filePath = path.join(ROOT, urlPath);

  if (!filePath.startsWith(ROOT)) { res.writeHead(403); return res.end('Forbidden'); }

  fs.readFile(filePath, (err, data) => {
    if (err) { res.writeHead(404); return res.end('Not found: ' + urlPath); }
    const ext = path.extname(filePath).toLowerCase();
    res.writeHead(200, { 'Content-Type': MIME[ext] || 'application/octet-stream' });
    res.end(data);
  });
}).listen(PORT, () => {
  console.log(`PropVista running at http://localhost:${PORT}/`);
  console.log(`  Website: http://localhost:${PORT}/website/`);
  console.log(`  Admin:   http://localhost:${PORT}/admin/`);
});
