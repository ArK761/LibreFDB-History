<?php

namespace ArK761\LibreFdbHistory\Support;

/** Text of the small NetBox tooltip: search of this MAC by MAC + reading of the whole NetBox index. */
class NetBoxTip
{
    public static function watch(array $w, callable $t): string
    {
        return $w['until']
            ? $t('netbox.idx_watch_until', ['min' => $w['every'], 'next' => $w['next'], 'until' => $w['until']])
            : $t('netbox.idx_watch', ['min' => $w['every'], 'next' => $w['next']]);
    }

    /** @return list<string> $mac null = only the lines about the index */
    public static function lines(array $idx, ?string $mac, callable $t): array
    {
        $out = [];
        if ($mac !== null && ($idx['every'] ?? 0) > 0) {
            $out[] = isset($idx['watch'][$mac]) ? self::watch($idx['watch'][$mac], $t) : $t('netbox.idx_nowatch');
        }
        if ($idx['at']) {
            $out[] = $t('netbox.idx_at', ['at' => $idx['at']]);
            $out[] = $t('netbox.idx_next', ['time' => $idx['next']]);
        } else {
            $out[] = $t('netbox.idx_never');
        }

        return $out;
    }
}
