<?php
declare(strict_types=1);

namespace SigTr;

use SigTr\Gtfs\Importer;
use SigTr\Network\Builder;

/** Fona darbi: ikdienas GTFS imports un datu pārbūve. */
final class Jobs
{
    /** @return array{ok:bool,message:string} */
    public static function importGtfs(string $trigger, string $source = ''): array
    {
        $lock = (int) Db::setting('import_lock', '0');
        if ($lock > time() - 900) {
            return ['ok' => false, 'message' => 'Imports jau notiek.'];
        }
        Db::setSetting('import_lock', (string) time());
        $state = json_decode(Db::setting('import_state', '{}'), true) ?: [];
        $state['last_attempt'] = date('c');
        $state['trigger'] = $trigger;
        try {
            $hol = array_map(static fn($p) => [str_replace('-', '', $p[0]), str_replace('-', '', $p[1])], Settings::holidays());
            $res = (new Importer(Settings::routes(), $hol, Settings::routeMeta(), $source))->run();
            Db::tx(static function () use ($res) {
                Db::insert('INSERT INTO gtfs_snapshot (imported_at, source_sha256, stats, payload) VALUES (?,?,?,?)', [
                    Db::now(), $res['sha256'], json_encode($res['stats']), json_encode($res['routes'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
                // Patur pēdējos 7 momentuzņēmumus (atjaunošanai).
                $keep = Db::all('SELECT id FROM gtfs_snapshot ORDER BY id DESC LIMIT 7');
                if (count($keep) === 7) {
                    Db::exec('DELETE FROM gtfs_snapshot WHERE id < ?', [(int) end($keep)['id']]);
                }
            });
            $b = Builder::rebuild();
            $state['last_success'] = date('c');
            $state['last_error'] = '';
            $state['stats'] = $res['stats'] + ['network_bytes' => $b['bytes']];
            $out = ['ok' => true, 'message' => sprintf('GTFS atjaunots: %d maršruti, %d reisi, %d virzieni ar ceļa līniju.', $res['stats']['routes'], $res['stats']['trips'], $res['stats']['dirs_with_shape'])];
        } catch (\Throwable $e) {
            // Kļūdas teksts bez failu ceļiem; detalizēti - Application Insights / App Service žurnālā.
            error_log('[sigtr] GTFS import failed: ' . $e->getMessage());
            $state['last_error'] = mb_substr((string) preg_replace('#(/[^\s]+)+#', '[ceļš]', $e->getMessage()), 0, 300);
            $out = ['ok' => false, 'message' => 'Imports neizdevās: ' . $state['last_error']];
        } finally {
            Db::setSetting('import_lock', '0');
        }
        Db::setSetting('import_state', json_encode($state, JSON_UNESCAPED_UNICODE));
        return $out;
    }
}
