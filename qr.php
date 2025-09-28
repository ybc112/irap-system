<?php
// 自动推断当前站点基地址（协议+域名+端口）
function current_base_url() {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
    // 站点根目录推断：本项目位于 /wenjuan 根下（按你的目录结构），也支持反向代理根部署
    // 优先使用访问路径的根
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    // 去掉文件名部分，只保留目录层级
    $dir = rtrim(str_replace('\\', '/', dirname($uri)), '/');
    if ($dir === '' || $dir === '.') $dir = '/';
    // 如果目录不是根，尝试定位到项目根（含 wenjuan）
    if (strpos($dir, '/wenjuan') === false) {
        // 尝试用脚本真实路径反推
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        if ($script && ($pos = strpos($script, '/wenjuan')) !== false) {
            $dir = substr($script, 0, $pos + strlen('/wenjuan'));
        }
    } else {
        // 截断到 /wenjuan
        $dir = substr($dir, 0, strpos($dir, '/wenjuan') + strlen('/wenjuan'));
    }
    // 规范化
    if ($dir !== '/' && substr($dir, -1) === '/') $dir = rtrim($dir, '/');
    return $scheme . '://' . $host . $dir;
}

$base = htmlspecialchars($_GET['base'] ?? current_base_url(), ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>访问入口二维码</title>
<link rel="preconnect" href="https://cdn.jsdelivr.net">
<style>
*{box-sizing:border-box} body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft YaHei",Arial,sans-serif;background:#f5f7fb;color:#222;margin:0}
.header{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;padding:24px 16px}
.container{max-width:1100px;margin:0 auto;padding:20px}
.panel{background:#fff;border-radius:14px;padding:20px;box-shadow:0 8px 24px rgba(0,0,0,.08);margin-top:-32px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:20px;margin-top:18px}
.card{background:#fff;border:1px solid #eef1f6;border-radius:12px;padding:16px;display:flex;flex-direction:column;align-items:center;justify-content:center}
.card h3{margin:8px 0 6px;font-size:16px}
.url{font-size:12px;color:#666;text-align:center;word-break:break-all}
.qr{width:200px;height:200px;margin:10px auto;border:1px dashed #e5e7ef;border-radius:10px;display:flex;align-items:center;justify-content:center;background:#fafbff}
.row{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.input{flex:1;min-width:240px;padding:10px 12px;border:1px solid #d9dfea;border-radius:8px;font-size:14px}
.btn{background:#667eea;color:#fff;border:none;border-radius:8px;padding:10px 16px;font-size:14px;cursor:pointer}
.btn.secondary{background:#20c997}
.tips{font-size:12px;color:#666;margin-top:8px}
.footer{margin-top:18px;font-size:12px;color:#888;text-align:center}
.badge{display:inline-block;background:#fff;color:#764ba2;border-radius:999px;padding:4px 10px;margin-left:8px;font-size:12px}
</style>
</head>
<body>
  <div class="header">
    <div class="container">
      <h1>访问入口二维码 <span class="badge">公网/局域网均可</span></h1>
      <div class="tips">默认使用当前访问域名。若你已有公网域名或IP:端口，可在下方输入并生成二维码。</div>
    </div>
  </div>

  <div class="container">
    <div class="panel">
      <div class="row">
        <input id="baseInput" class="input" value="<?php echo $base; ?>" placeholder="例如：https://your-domain.com/wenjuan 或 http://公网IP:端口/wenjuan">
        <button class="btn" onclick="applyBase()">应用地址</button>
        <button class="btn secondary" onclick="downloadAll()">一键下载全部二维码</button>
      </div>
      <div class="tips">提示：把此页通过公网访问（你的域名或云服务器IP），二维码即可供被试扫码进入。</div>

      <div class="grid" style="margin-top:20px">
        <div class="card">
          <div class="qr" id="qr-login"></div>
          <h3>学生登录</h3>
          <div class="url" id="url-login"></div>
        </div>
        <div class="card">
          <div class="qr" id="qr-test"></div>
          <h3>测试列表</h3>
          <div class="url" id="url-test"></div>
        </div>
        <div class="card">
          <div class="qr" id="qr-admin"></div>
          <h3>管理员后台</h3>
          <div class="url" id="url-admin"></div>
        </div>
        <div class="card">
          <div class="qr" id="qr-custom"></div>
          <h3>自定义链接</h3>
          <div class="row" style="width:100%;margin-top:6px">
            <input id="customPath" class="input" placeholder="/test_session.php?questionnaire_id=1 或 任意完整URL">
            <button class="btn" onclick="makeCustom()">生成</button>
          </div>
          <div class="url" id="url-custom"></div>
        </div>
      </div>

      <div class="footer">如二维码未显示，请确认可访问 jsDelivr CDN，或告诉我改为本地二维码库版本。</div>
    </div>
  </div>

<script>
(function injectQRCode(cb){
  // 主CDN
  const urls = [
    'https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js',
    'https://unpkg.com/qrcodejs@1.0.0/qrcode.min.js',
    'https://cdn.bootcdn.net/ajax/libs/qrcodejs/1.0.0/qrcode.min.js'
  ];
  let i = 0;
  function loadNext(){
    if (i >= urls.length) return cb(false);
    const s = document.createElement('script');
    s.src = urls[i++];
    s.onload = ()=>cb(true);
    s.onerror = loadNext;
    document.head.appendChild(s);
  }
  loadNext();
})(function(libOk){
  const qs = new URLSearchParams(location.search);
  let base = document.getElementById('baseInput').value.trim();

  function buildUrls() {
    try {
      if (!/^https?:\/\//i.test(base)) {
        const loc = location.origin;
        if (base.startsWith('/')) base = loc + base;
        else base = loc + '/' + base.replace(/^\.?\/*/, '');
        document.getElementById('baseInput').value = base;
      }
      base = base.replace(/\/+$/, '');
    } catch (e) {}
    return {
      login: base + '/index.php',
      test: base + '/test.php',
      admin: base + '/admin/'
    };
  }

  function setQRCanvas(elId, url, urlTextId) {
    const box = document.getElementById(elId);
    box.innerHTML = '';
    if (libOk && window.QRCode) {
      new QRCode(box, { text: url, width: 200, height: 200, colorDark:"#1f2d3d", colorLight:"#ffffff", correctLevel: QRCode.CorrectLevel.M });
    } else {
      // 库加载失败：使用在线图片接口兜底（无需JS库）
      const img = new Image();
      img.width = 200; img.height = 200;
      img.alt = 'QR';
      img.src = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' + encodeURIComponent(url);
      box.appendChild(img);
      const footer = document.querySelector('.footer');
      if (footer) footer.textContent = '已使用在线二维码图片接口兜底，如需纯离线版本请告知我改为本地库。';
    }
    document.getElementById(urlTextId).textContent = url;
  }

  function renderAll() {
    const urls = buildUrls();
    setQRCanvas('qr-login', urls.login, 'url-login');
    setQRCanvas('qr-test', urls.test, 'url-test');
    setQRCanvas('qr-admin', urls.admin, 'url-admin');
  }

  window.applyBase = function(){
    base = document.getElementById('baseInput').value.trim();
    renderAll();
  };

  window.makeCustom = function(){
    const path = document.getElementById('customPath').value.trim();
    if (!path) return;
    const url = /^https?:\/\//i.test(path) ? path : (base.replace(/\/+$/, '') + (path.startsWith('/') ? path : '/' + path));
    setQRCanvas('qr-custom', url, 'url-custom');
  };

  window.downloadAll = function(){
    const map = { 'qr-login':'登录.png','qr-test':'测试列表.png','qr-admin':'管理员后台.png','qr-custom':'自定义.png' };
    Object.keys(map).forEach(id=>{
      const el = document.querySelector('#'+id+' img') || document.querySelector('#'+id+' canvas');
      if (!el) return;
      let dataURL;
      if (el.tagName.toLowerCase()==='canvas') dataURL = el.toDataURL('image/png');
      else dataURL = el.src;
      const a=document.createElement('a'); a.href=dataURL; a.download=map[id]; a.click();
    });
  };

  renderAll();
});
</script>
</body>
</html>