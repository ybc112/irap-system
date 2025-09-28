# 🆓 IRAP系统免费部署方案

## 🌟 推荐免费部署平台

### 1. **Vercel (推荐指数: ⭐⭐⭐⭐⭐)**
- **优势**: 全球CDN，部署简单，GitHub集成
- **限制**: 主要支持静态网站和Serverless函数
- **适用性**: 需要改造为前后端分离架构
- **费用**: 完全免费
- **网址**: https://vercel.com

### 2. **Netlify (推荐指数: ⭐⭐⭐⭐)**
- **优势**: 易用，支持表单处理，自动部署
- **限制**: 主要支持静态网站
- **适用性**: 需要改造为JAMstack架构
- **费用**: 免费版每月100GB带宽
- **网址**: https://netlify.com

### 3. **Railway (推荐指数: ⭐⭐⭐⭐⭐)**
- **优势**: 支持PHP+MySQL，类似Heroku
- **限制**: 免费版有使用时间限制
- **适用性**: 直接支持PHP项目
- **费用**: 免费版每月$5额度
- **网址**: https://railway.app

### 4. **Render (推荐指数: ⭐⭐⭐⭐)**
- **优势**: 支持多种语言，包括PHP
- **限制**: 免费版服务会休眠
- **适用性**: 支持PHP+PostgreSQL
- **费用**: 免费版有限制
- **网址**: https://render.com

### 5. **Heroku (推荐指数: ⭐⭐⭐)**
- **优势**: 老牌PaaS平台
- **限制**: 2022年11月停止免费计划
- **适用性**: 需要付费
- **费用**: 最低$7/月
- **网址**: https://heroku.com

## 🎯 最佳免费方案推荐

### 方案一: Railway + MySQL (强烈推荐)

**为什么选择Railway:**
- ✅ 原生支持PHP项目
- ✅ 提供免费MySQL数据库
- ✅ 自动HTTPS证书
- ✅ 简单的部署流程
- ✅ 每月$5免费额度

**部署步骤:**
1. 注册Railway账号
2. 连接GitHub仓库
3. 选择PHP模板
4. 添加MySQL服务
5. 配置环境变量
6. 自动部署

### 方案二: 000webhost (传统免费主机)

**特点:**
- ✅ 支持PHP + MySQL
- ✅ 1GB存储空间
- ✅ 10GB月流量
- ✅ 免费子域名
- ❌ 有广告显示
- ❌ 性能一般

**网址**: https://www.000webhost.com

### 方案三: InfinityFree

**特点:**
- ✅ 无限存储和流量
- ✅ PHP + MySQL支持
- ✅ 免费子域名
- ❌ 有使用限制
- ❌ 不支持某些PHP函数

**网址**: https://infinityfree.net

## 🚀 Railway部署详细教程

### 步骤1: 准备代码仓库
```bash
# 1. 创建GitHub仓库
# 2. 上传IRAP项目代码
# 3. 添加railway.json配置文件
```

### 步骤2: 创建railway.json
```json
{
  "build": {
    "builder": "NIXPACKS"
  },
  "deploy": {
    "startCommand": "php -S 0.0.0.0:$PORT -t .",
    "healthcheckPath": "/",
    "healthcheckTimeout": 100
  }
}
```

### 步骤3: 配置数据库
```php
// 在Railway中添加MySQL插件
// 获取数据库连接信息
$host = $_ENV['MYSQLHOST'];
$database = $_ENV['MYSQLDATABASE'];
$username = $_ENV['MYSQLUSER'];
$password = $_ENV['MYSQLPASSWORD'];
$port = $_ENV['MYSQLPORT'];
```

### 步骤4: 环境变量配置
```
MYSQLHOST=containers-us-west-xxx.railway.app
MYSQLDATABASE=railway
MYSQLUSER=root
MYSQLPASSWORD=xxx
MYSQLPORT=6543
```

## 🎓 教育优惠方案

### 1. **GitHub Student Pack**
- 包含多个云服务免费额度
- DigitalOcean $200额度
- Azure $100额度
- 需要学生邮箱验证

### 2. **阿里云学生机**
- 9.5元/月轻量应用服务器
- 1核2GB配置
- 40GB SSD硬盘
- 需要学生认证

### 3. **腾讯云学生机**
- 10元/月云服务器
- 1核2GB配置
- 50GB云硬盘
- 需要学生认证

## 📱 移动端友好的部署方案

### Termux + PHP (Android)
```bash
# 在Android手机上运行
pkg install php mysql
php -S 0.0.0.0:8080
```

### 内网穿透方案
- **ngrok**: 免费版有限制
- **frp**: 开源免费
- **花生壳**: 免费版1GB流量

## 🔧 快速部署脚本 (Railway)

### 创建Dockerfile
```dockerfile
FROM php:8.0-apache

# 安装MySQL扩展
RUN docker-php-ext-install pdo pdo_mysql mysqli

# 复制项目文件
COPY . /var/www/html/

# 设置权限
RUN chown -R www-data:www-data /var/www/html
RUN chmod -R 755 /var/www/html

EXPOSE 80
```

### 创建composer.json
```json
{
    "require": {
        "php": "^7.4|^8.0"
    },
    "scripts": {
        "post-install-cmd": [
            "php -r \"copy('.env.example', '.env');\""
        ]
    }
}
```

## 💡 部署建议

### 最经济方案 (完全免费)
1. **Railway** - 用于托管应用
2. **PlanetScale** - 免费MySQL数据库
3. **Cloudflare** - 免费CDN和域名

### 最稳定方案 (低成本)
1. **阿里云学生机** - 9.5元/月
2. **腾讯云学生机** - 10元/月
3. **DigitalOcean** - $6/月 (GitHub学生包有$200额度)

### 校内部署方案 (推荐)
1. 联系学校信息中心
2. 申请内网服务器
3. 使用我们提供的部署脚本
4. 成本最低，最稳定

## 🆘 技术支持

如果选择免费部署方案，我可以帮您:
1. 修改代码适配云平台
2. 创建部署配置文件
3. 解决部署过程中的问题
4. 优化性能和安全性

您倾向于哪种部署方案？我可以为您提供详细的部署指导。