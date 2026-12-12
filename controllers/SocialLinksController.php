<?php

declare(strict_types=1);

namespace Osmium\Services\OsmiumSocialLinks\Controllers;

use Osmium\Modules\Admin\Core\AdminController;
use Osmium\Services\OsmiumSocialLinks\Models\OsmiumSocialLinksConfig;

/**
 * Social links settings: a full-page form POST/redirect flow, like Cookie Consent and Schema.
 *
 * Routes:
 *   - index() → /admin/social-links/  (GET shows the form, POST saves it)
 */
class SocialLinksController extends AdminController
{
    private const CONFIG_FILE_PATH = 'app/config/services/osmium-social-links.json.php';

    public function index(): void
    {
        $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($isPost) $this->handleSubmit();

        $config = OsmiumSocialLinksConfig::get();
        $this->data['admin']['links'] = $config['links'];
        $this->data['admin']['networks'] = OsmiumSocialLinksConfig::NETWORKS;
        $this->data['admin']['settingsSaved'] = $_SESSION['social_links_saved'] ?? false;
        $this->data['admin']['settingsError'] = $_SESSION['social_links_error'] ?? false;
        unset($_SESSION['social_links_saved'], $_SESSION['social_links_error']);

        $this->setView('social-links/index.phtml');
    }

    private function handleSubmit(): void
    {
        $csrfValid = $this->admin->auth->validateCsrf();
        if (!$csrfValid) {
            $_SESSION['social_links_error'] = 'Invalid form submission. Please try again.';
            $this->redirect('social-links/');
        }

        $config = OsmiumSocialLinksConfig::get();
        $current = $config['links'];
        $errors = [];
        $links = [];

        foreach (OsmiumSocialLinksConfig::NETWORKS as $network => $label) {
            $links[$network] = $this->readUrl(
                network: $network,
                label: $label,
                current: $current[$network],
                errors: $errors,
            );
        }

        $this->saveConfig(links: $links);

        $this->admin->model->changelog->log(description: 'Updated social links', recordType: 'settings');

        OsmiumSocialLinksConfig::clearCache();

        $_SESSION['social_links_saved'] = true;
        if ($errors) $_SESSION['social_links_error'] = \implode(' ', $errors);
        $this->redirect('social-links/');
    }

    /** @param list<string> $errors */
    private function readUrl(string $network, string $label, string $current, array &$errors): string
    {
        $value = \trim((string) ($_POST[$network] ?? ''));
        $isEmpty = $value === '';
        if ($isEmpty) return '';

        $isHttp = (bool) \preg_match('#^https?://[^\s]+$#i', $value);
        if ($isHttp) return $value;

        $errors[] = "{$label} must be a full link starting with https:// - kept the previous value.";
        return $current;
    }

    /** @param array<string, string> $links */
    private function saveConfig(array $links): void
    {
        $dir = \dirname(self::CONFIG_FILE_PATH);
        $dirExists = \is_dir($dir);
        if (!$dirExists) \mkdir(directory: $dir, permissions: 0755, recursive: true);

        $json = \json_encode(
            value: ['socialLinks' => ['links' => $links]],
            flags: JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        \file_put_contents(self::CONFIG_FILE_PATH, "<?php exit(); ?>\n" . $json . "\n");
    }
}
