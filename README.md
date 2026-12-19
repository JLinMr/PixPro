<div align="center">
    <img src="static/favicon.svg" width="100" height="100">
    <h1>PixPro</h1>
    <p>一个高效、简洁的图片上传系统，支持多种存储方式，包括本地存储、阿里云OSS、S3存储、又拍云存储，另可通过挂载扩展更多存储方式</p>
    <p align="center">🎮 在线演示：
      <a href="https://dev.bsgun.cn" target="_blank">
        https://dev.bsgun.cn
      </a>
      <p>演示站点更新较频繁，可能与实际效果存在差异</p>
    </p>
      <p style="color:rgb(247, 138, 138);">本站为公开演示环境，所有上传内容都对访客可见，且可能被他人恶意删除。请勿在此上传任何重要或私密文件，本站不保障文件安全与留存。</p>
</div>

## ✨ 特性

- 🚀 **高效压缩** - 集成强大的图片压缩功能，支持自定义压缩率，提升图片加载速度
- 🌐 **多种格式** - 支持多种图片格式，包括 JPEG、PNG、GIF、WebP、SVG 等，支持输出原格式、WebP、AVIF格式
- 💾 **多种存储** - 支持本地存储、阿里云OSS、S3存储、又拍云存储，另可通过挂载扩展更多存储方式
- 🎨 **优雅界面** - 简洁的前端界面，支持拖拽、粘贴、链接、批量等多种上传方式
- 📊 **便捷管理** - 清爽的后台布局，图片灯箱预览，复制，删除等...
- 🗄️ **轻量数据库** - 使用 SQLite 数据库，无需额外配置，开箱即用

## 🐳 Docker 自行打包（可选）

不提供预构建镜像(懒得维护)，需要 Docker 的用户可在项目根目录自行构建：

## 🚀 快速开始

1. 下载最新版本源码
2. 上传到网站根目录
3. 访问网站，根据向导完成安装
4. 按照提示完成环境检测和管理员账号设置
5. 安装完成后会自动跳转到首页

## 📋 环境要求

- PHP >= 7.2（Docker 镜像基于 PHP 8.1）
- SQLite（使用 PDO SQLite 扩展）
- PHP 必需扩展：
  - PDO SQLite
  - Imagick（图片处理）
  - GD（WebP 等格式输出，需支持 WebP）
  - Fileinfo（文件类型检测）
- PHP 可选扩展：
  - EXIF（图片元数据读取）

## 🔗 Twikoo 集成

> 兼容了Twikoo的兰空图床格式，所以可以直接使用兰空图床的配置

### 1. Nginx 伪静态（Twikoo 上传 + 敏感文件防护）

```nginx
# 敏感文件 / 源码目录不可直链
location ~ /\.env { deny all; return 403; }
location ~* /(database\.db|上传日志\.txt)$ { deny all; return 403; }
location ~ /\.git { deny all; return 403; }
location ^~ /vendor/ { deny all; return 403; }
location ~* ^/composer\.(json|lock)$ { deny all; return 403; }

# 上传目录禁止执行 PHP
location ^~ /i/ {
    location ~ \.php$ { deny all; return 403; }
}

# Twikoo / 兰空兼容上传接口
location / {
    if (!-e $request_filename) {
        rewrite ^/api/v1/upload$ /api.php last;
    }
}
```

Apache 用户可依赖仓库自带的根目录 `.htaccess`、`i/.htaccess`、`vendor/.htaccess`。

### 2. Twikoo 后台配置

参考兰空图床的配置即可，在 Twikoo 管理面板中设置以下参数：

- `IMAGE_CDN`：设置为你的图床域名，例如 `https://your-domain.com/`
- `IMAGE_CDN_TOKEN`：设置为你的图床 Token

## 🔒 安全说明

- 上传后缀只认文件内容 MIME，不再用客户端文件名
- Apache：挡 `.env` / `database.db` / 日志 / `.git` / `vendor`；`i/` 禁执行 PHP
- Nginx：见上方「伪静态」完整示例（`.htaccess` 对 Nginx 无效）
- 登录失败有 IP 限速；登录成功会刷新 Session，缓解会话固定
- 建议配置 `.env` 的 `APP_URL` 或后台 `local_cdn_domain`，避免本地存储图片 URL 被 Host 头影响
- 开启 `ALLOW_PASSWORD_RESET` 时务必同时设置 `PASSWORD_RESET_KEY`，用完立即关闭
- MySQL→SQLite 迁移完成后请删除或移走 `migrate.php`

## 🔧 配置说明

### 环境变量配置

安装完成后，系统会在根目录生成 `.env` 文件，包含以下配置：

```env
# 站点公网地址（建议配置，避免本地存储图片 URL 被 Host 头影响）
APP_URL = https://your-domain.com

# 演示模式配置
# 开启后：首页和设置页面会显示演示站点提示、禁止保存设置修改、所有图片公开可见且可能被删除
DEMO_MODE = false

# 密码重置功能（默认关闭）
# 使用方法：
# 1. 将下方的 false 改为 true
# 2. （推荐）设置 PASSWORD_RESET_KEY
# 3. 访问登录页面重置，完成后立即改回 false
ALLOW_PASSWORD_RESET = false
PASSWORD_RESET_KEY =
```

## 🔌 Typora 集成

本程序支持通过 Upgit 在 Typora 中使用，配置步骤如下：

1. 下载 [Upgit](https://coobl.lanzouq.com/i5ZZ82ohf8sf)

2. 修改 `config.toml` 文件：

```toml
default_uploader = "PixPro"

[uploaders.PixPro]
request_url = "https://your-domain.com/api.php"
token = "YOUR_TOKEN"
```

3. 在 Typora 偏好设置中：
   - 转到「图像」选项卡
   - 选择「自定义命令」作为图像上传器
   - 输入 Upgit 程序路径
   
![Typora配置示例](https://cdn.dusays.com/2022/05/459-2.jpg)

## CDN赞助

本项目 CDN 加速及安全防护由 Tencent EdgeOne 赞助：EdgeOne 提供长期有效的免费套餐，包含不限量的流量和请求，覆盖中国大陆节点，且无任何超额收费，感兴趣的朋友可以去 EdgeOne 官网获取

<a href="https://edgeone.ai/zh?from=github" target="_blank" >
    最佳亚洲 CDN、Edge 和安全解决方案 - 腾讯 EdgeOne
<img src="https://edgeone.ai/media/34fe3a45-492d-4ea4-ae5d-ea1087ca7b4b.png" width="500" height="100">
</a>

## 📝 许可证

[MIT License](LICENSE)
