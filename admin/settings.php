<?php
/**
 * 设置 AJAX API：保存配置 / 测存储 / 优化库 / 检测更新
 * 表单 HTML 见 settings_lib.php，由 index.php 渲染
 */
session_status() === PHP_SESSION_NONE && session_start();
header('Cache-Control: private, no-store');

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/http.php';
require_once __DIR__ . '/settings_lib.php';

if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
    header('HTTP/1.1 403 Forbidden');
    exit('禁止直接访问');
}

if (empty($_SESSION['loggedin'])) {
    jsonExit(['success' => false, 'message' => '未登录'], 403);
}

$pdo = Database::getInstance()->getConnection();
$demoMode = ($_ENV['DEMO_MODE'] ?? 'false') === 'true';

if (!empty($_POST['action'])) {
    validateCsrfToken();

    try {
        switch ($_POST['action']) {
            case 'test_storage':
                if (empty($_POST['storage_type'])) {
                    throw new Exception('未指定存储类型');
                }

                require_once __DIR__ . '/../includes/storage.php';
                $storageType = $_POST['storage_type'];
                $config = buildConfigFromPost($pdo, $_POST);

                if ($message = validateStorageTestConfig($storageType, $config)) {
                    jsonExit(['success' => false, 'message' => $message]);
                }

                try {
                    StorageHelper::testConnection($storageType, $config);
                    jsonExit(['success' => true, 'message' => '存储连接测试成功']);
                } catch (Exception $e) {
                    error_log('存储连接测试失败: ' . ($e->getMessage() ?: '未知错误'));
                    jsonExit([
                        'success' => false,
                        'message' => '存储连接失败，请检查配置'
                    ]);
                }
                break;

            case 'check_update':
                $currentVersion = json_decode(file_get_contents(__DIR__ . '/../package.json'), true)['version'] ?? '2.0';

                $context = stream_context_create([
                    'http' => [
                        'header' => "User-Agent: PHP\r\nAccept: application/vnd.github.v3+json",
                        'timeout' => 10
                    ]
                ]);

                $response = @file_get_contents('https://api.github.com/repos/JLinMr/PixPro/releases/latest', false, $context);
                if (!$response) throw new Exception('无法连接到 GitHub API');

                $latestVersion = ltrim(json_decode($response, true)['tag_name'] ?? '', 'v');
                $compareResult = version_compare($currentVersion, $latestVersion);

                $isDev = $compareResult > 0;
                $hasUpdate = $compareResult < 0;

                jsonExit([
                    'success' => true,
                    'current' => $currentVersion,
                    'latest' => $latestVersion,
                    'hasUpdate' => $hasUpdate,
                    'isDev' => $isDev,
                    'url' => $isDev ? 'https://github.com/JLinMr/PixPro/tree/dev' : 'https://github.com/JLinMr/PixPro/releases/latest',
                    'message' => $isDev ? "您正在使用测试版本 V{$currentVersion}"
                        : ($hasUpdate ? "发现新版本 V{$latestVersion}" : '已是最新版本')
                ]);

            case 'optimize_db':
                $result = Database::optimize($pdo);

                jsonExit([
                    'success' => true,
                    'message' => '数据库优化完成，图片计数已同步',
                    'saved' => $result['saved'],
                    'image_count' => $result['image_count'],
                ]);

            default:
                throw new Exception('未知操作');
        }
    } catch (Exception $e) {
        error_log('设置操作失败: ' . ($e->getMessage() ?: '未知错误'));
        jsonExit(['success' => false, 'message' => '操作失败，请稍后重试'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrfToken();

    if ($demoMode) {
        jsonExit(['success' => false, 'message' => '演示模式下禁止修改设置']);
    }

    try {
        $pdo->beginTransaction();

        if (!empty($_POST['token'])) {
            $stmt = $pdo->prepare("UPDATE users SET token = ? WHERE id = ?");
            $stmt->execute([$_POST['token'], $_SESSION['user_id']]);
        }

        if (!empty($_POST['storage'])) {
            $storageConfig = Database::getStorageConfig($_POST['storage']);
            if ($storageConfig) {
                $existingKeys = array_column($pdo->query("SELECT `key` FROM configs")->fetchAll(PDO::FETCH_ASSOC), 'key');
                $insertStmt = $pdo->prepare("INSERT INTO configs (`key`, value, description) VALUES (?, ?, ?)");
                $updateDescStmt = $pdo->prepare("UPDATE configs SET description = ? WHERE `key` = ?");
                foreach ($storageConfig['configs'] as $config) {
                    if (!in_array($config['key'], $existingKeys)) {
                        $insertStmt->execute([$config['key'], $config['default'], $config['description'] ?? '']);
                    } else {
                        $updateDescStmt->execute([$config['description'] ?? '', $config['key']]);
                    }
                }
            }
        }

        $allowedKeys = getAllowedSettingKeys();
        $stmt = $pdo->prepare("UPDATE configs SET value = ? WHERE `key` = ?");
        foreach ($_POST as $key => $value) {
            if (!in_array($key, $allowedKeys, true)) {
                continue;
            }
            $stmt->execute([normalizeConfigValue($key, (string)$value), $key]);
        }

        $pdo->commit();
        Database::clearConfigCache();
        jsonExit(['success' => true, 'message' => '设置已更新']);
    } catch (Exception $e) {
        $pdo->rollback();
        error_log('设置更新失败: ' . ($e->getMessage() ?: '未知错误'));
        jsonExit(['success' => false, 'message' => '更新失败，请稍后重试']);
    }
}

jsonExit(['success' => false, 'message' => '不支持的请求'], 405);
