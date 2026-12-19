<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../includes/database.php';

if (file_exists(PIXPRO_ROOT . '/.env')) {
    header('Location: /');
    exit;
}

if (file_exists(PIXPRO_ROOT . '/database.db')) {
    http_response_code(403);
    exit('检测到 PixPro 似乎已安装。请恢复 .env 文件，或手动移除 database.db 后再重新安装。');
}

$step = isset($_GET['step']) ? (int)$_GET['step'] : 0;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 1) {
    try {
        $pdo = new PDO('sqlite:' . PIXPRO_ROOT . '/database.db');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->beginTransaction();
        
        createPixProTables($pdo);
        handleAdminUser($pdo);
        initializeDefaultConfigs($pdo);
        saveConfig();
        
        $pdo->commit();
        header('Location: /');
        exit;
    } catch (Exception $e) {
        if (isset($pdo)) $pdo->rollback();
        $error = '安装失败：' . $e->getMessage();
    }
}

function createPixProTables(PDO $pdo) {
    $pdo->exec(
        'CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username VARCHAR(255) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            token VARCHAR(32) NOT NULL UNIQUE
        )'
    );
    $pdo->exec(
        'CREATE TABLE configs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            `key` VARCHAR(50) NOT NULL UNIQUE,
            value TEXT,
            description VARCHAR(255),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )'
    );
    $pdo->exec(
        'CREATE TABLE images (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
            url VARCHAR(255) NOT NULL,
            path VARCHAR(255) NOT NULL,
            storage VARCHAR(50) NOT NULL,
            size INTEGER NOT NULL,
            upload_ip VARCHAR(45) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )'
    );
    foreach ([
        'CREATE INDEX idx_images_user_created ON images(user_id, created_at)',
        'CREATE INDEX idx_images_ip_created ON images(upload_ip, created_at)',
        'CREATE INDEX idx_images_path ON images(path)',
        'CREATE INDEX idx_images_id_desc ON images(id DESC)',
    ] as $sql) {
        $pdo->exec($sql);
    }
}

function initializeDefaultConfigs(PDO $pdo) {
    $stmt = $pdo->prepare('INSERT INTO configs (`key`, value, description) VALUES (?, ?, ?)');
    foreach ([
        ['storage', 'local', '存储方式'],
        ['url_prefix', '', '图片代理'],
        ['per_page', '20', '每页显示数量'],
        ['login_restriction', 'false', '登录保护'],
        ['max_file_size', '5242880', '最大文件大小'],
        ['max_uploads_per_day', '50', '每日上传限制'],
        ['output_format', 'webp', '输出图片格式'],
        ['image_count', '0', '图片总数缓存'],
    ] as $config) {
        $stmt->execute($config);
    }
}

function handleAdminUser($pdo) {
    $username = $_POST['adminUser'];
    $password = password_hash($_POST['adminPass'], PASSWORD_DEFAULT);
    $token = bin2hex(random_bytes(16));

    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);

    if ($stmt->fetch()) {
        $pdo->prepare("UPDATE users SET password = ?, token = ? WHERE username = ?")
            ->execute([$password, $token, $username]);
    } else {
        $pdo->prepare("INSERT INTO users (username, password, token) VALUES (?, ?, ?)")
            ->execute([$username, $password, $token]);
    }
}

function saveConfig() {
    $content = <<<ENV
# 站点公网地址（强烈建议配置；未配置时可能被 Host 头影响本地存储图片 URL）
# 例：https://img.example.com 或 http://127.0.0.1:8080
APP_URL =

# 演示模式配置
# 开启后：首页和设置页面会显示演示站点提示、禁止保存设置修改、所有图片公开可见且可能被删除
DEMO_MODE = false

# 密码重置功能（默认关闭）
# 使用方法：
# 1. 将下方的 false 改为 true
# 2. （推荐）设置 PASSWORD_RESET_KEY，重置时必须填写该密钥
# 3. 访问登录页面，点击「忘记密码」重置密码
# 4. 重置完成后立即改回 false，并清空 PASSWORD_RESET_KEY
# 警告：仅开启 ALLOW_PASSWORD_RESET 且未设密钥时，知道用户名即可改密！
ALLOW_PASSWORD_RESET = false
PASSWORD_RESET_KEY =

# MySQL → SQLite 迁移开关（默认关闭；仅迁移时临时开启，完成后删除 migrate.php）
ALLOW_MIGRATE = false
ENV;
    
    file_put_contents(PIXPRO_ROOT . '/.env', $content);
    chmod(PIXPRO_ROOT . '/.env', 0600);
}

function checkEnvironment() {
    $checks = [
        ['PHP 版本', '≥ 7.0', phpversion(), version_compare(phpversion(), '7.0.0', '>=')],
        ['SQLite', 'PDO SQLite扩展', null, 'pdo_sqlite'],
        ['IMAGICK', '必需', null, 'imagick'],
        ['EXIF', '可选', null, 'exif', true]
    ];
    
    $requirements = [];
    foreach ($checks as $check) {
        $isExtension = isset($check[3]) && is_string($check[3]);
        $loaded = $isExtension ? extension_loaded($check[3]) : $check[3];
        
        $requirements[$check[0]] = [
            'required' => $check[1],
            'current' => $check[2] ?? ($loaded ? '已安装' : '未安装'),
            'status' => $check[4] ?? $loaded
        ];
    }
    
    return $requirements;
}

if ($step === 0) {
    $requirements = checkEnvironment();
    $canProceed = !in_array(false, array_column($requirements, 'status'), true);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>网站安装</title>
    <link rel="shortcut icon" href="../static/favicon.svg">
    <link rel="stylesheet" href="/static/css/auth/install.css">
</head>
<body>
    <div class="auth-card glass">
        <h2>网站安装向导</h2>
        
        <?php if ($step === 0): ?>
            <table class="check-table">
                <tr>
                    <th>检测项目</th>
                    <th>要求</th>
                    <th>当前状态</th>
                </tr>
                <?php foreach ($requirements as $name => $req): ?>
                    <tr class="<?= $req['status'] ? 'success' : 'error' ?>">
                        <td><?= $name ?></td>
                        <td><?= $req['required'] ?></td>
                        <td><?= $req['current'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
            
            <div class="form-group">
                <?php if ($canProceed): ?>
                    <button type="button" class="glass-btn" onclick="location.href='?step=1'">下一步</button>
                <?php else: ?>
                    <div class="error-message">
                        请解决上述问题后继续安装
                        <a href="?step=1" class="force-install">强制安装</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <form method="POST">
                <div class="info-message">
                    <p>使用 SQLite 数据库，无需配置数据库连接</p>
                    <p>数据库文件将保存在: database.db</p>
                </div>
                <?php 
                $fields = [
                    ['adminUser', '管理员账号', 'text'],
                    ['adminPass', '管理员密码', 'password']
                ];
                foreach ($fields as [$id, $label, $type]): ?>
                    <div class="form-group">
                        <label for="<?= $id ?>"><?= $label ?></label>
                        <input type="<?= $type ?>" class="glass-input" id="<?= $id ?>" name="<?= $id ?>" required>
                    </div>
                <?php endforeach; ?>
                <div class="form-group">
                    <button type="submit" class="glass-btn">开始安装</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
    
    <?php if ($error): ?>
    <script type="module">
        import { toast } from '../static/js/core/ui.js';
        toast(<?= json_encode($error) ?>, 'error');
    </script>
    <?php endif; ?>
</body>
</html>
