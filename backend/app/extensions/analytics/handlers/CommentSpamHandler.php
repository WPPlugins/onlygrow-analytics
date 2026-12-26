<?php
namespace OnlygrowAnalytics\App\Analytics\Handlers;

defined('ABSPATH') || exit;

use Og;
use OgAware;
use OgAwareTrait;

final class CommentSpamHandler implements OgAware {
  use OgAwareTrait;

  public const FILE  = 'analytics/comment-spam.txt';
  public const EVERY = 6 * 3600;
  private const MAX_IPS = 5000;

  public function file(): string {
    return $this->og->storage(self::FILE);
  }

  public function run(bool $force = false): array {
    if (!Og::isWordPress() || !$this->og->helper('analytics:settings')->get('exclude_comment_spam')) {
      $this->og->file->delete($this->file());
      return ['ips' => 0, 'rules' => 0];
    }
    global $wpdb;
    $lines = [];
    foreach ($this->og->db->raw("SELECT DISTINCT comment_author_IP AS ip FROM {$wpdb->comments}
      WHERE comment_approved = 'spam' AND comment_author_IP <> '' ORDER BY comment_date_gmt DESC LIMIT " . self::MAX_IPS) as $r) {
      if (filter_var((string) $r['ip'], FILTER_VALIDATE_IP) !== false) {
        $lines['ip ' . $r['ip']] = true;
      }
    }
    $ips = count($lines);
    foreach (preg_split('/\R/', (string) get_option('disallowed_keys', '')) ?: [] as $raw) {
      $k = strtolower(trim($raw));
      if ($k === '') {
        continue;
      }
      if (filter_var($k, FILTER_VALIDATE_IP) !== false) {
        $lines['ip ' . $k] = true;
      } elseif (preg_match('/^\d{1,3}(\.\d{1,3}){1,2}\.$/', $k)) {
        $lines['ipp ' . $k] = true;
      } elseif (preg_match('/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $k)) {
        $lines['dom ' . $k] = true;
      }
    }
    $this->og->file->write($this->file(), implode("\n", array_keys($lines)) . "\n");
    return ['ips' => $ips, 'rules' => count($lines) - $ips];
  }
}

