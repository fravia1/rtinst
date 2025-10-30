<?php
/**
 * Core helper for the Public Traffic Limit plugin.
 */
class PublicTrafficLimit
{
    public static function loadConfig()
    {
        $conf = array();
        $confFile = dirname(__FILE__) . '/conf.php';
        if(file_exists($confFile))
        {
            include $confFile;
        }
        $localFile = dirname(__FILE__) . '/conf.php.local';
        if(file_exists($localFile))
        {
            include $localFile;
        }
        if(isset($publictrafficlimitConf) && is_array($publictrafficlimitConf))
        {
            $conf = $publictrafficlimitConf;
        }
        return $conf;
    }

    public static function getFrontendConfig(array $conf)
    {
        return array(
            'enabled' => !empty($conf['enabled']),
            'refreshMinutes' => isset($conf['ui_refresh_minutes']) ? (int)$conf['ui_refresh_minutes'] : 0,
        );
    }

    public static function apply(array $conf)
    {
        if(empty($conf['enabled']))
        {
            return array(
                'success' => true,
                'disabled' => true,
                'publicLimited' => 0,
                'released' => 0,
                'skipped' => 0,
            );
        }

        $mainFields = array('d.hash=', 'd.is_private=', 'd.ratio=');

        $torrents = self::fetchTorrentRows($mainFields);
        if($torrents === null)
        {
            return array(
                'success' => false,
                'error' => 'Unable to query torrent list from rTorrent',
            );
        }

        $publicLimitHashes = array();
        $privateHashes = array();
        $ratioGrace = isset($conf['ratio_grace']) ? (float)$conf['ratio_grace'] : 0.0;

        foreach($torrents as $entry)
        {
            if(!is_array($entry) || count($entry) < 3)
            {
                continue;
            }

            $hash = $entry[0];
            $isPrivateFlag = (int)$entry[1] === 1;
            $ratio = self::decodeRatio($entry[2]);

            $treatAsPublic = self::shouldTreatAsPublic($hash, $isPrivateFlag, $conf);

            if($treatAsPublic && ($ratioGrace <= 0 || $ratio < $ratioGrace))
            {
                $publicLimitHashes[] = $hash;
            }
            else
            {
                $privateHashes[] = $hash;
            }
        }

        $publicLimited = 0;
        $released = 0;

        if(!empty($publicLimitHashes))
        {
            $result = self::enforceRateLimits(
                $publicLimitHashes,
                self::kibToBytes(isset($conf['upload_limit_kib']) ? $conf['upload_limit_kib'] : 0),
                self::kibToBytes(isset($conf['download_limit_kib']) ? $conf['download_limit_kib'] : 0)
            );
            if(!$result['success'])
            {
                return $result;
            }
            $publicLimited = $result['count'];
        }

        if(!empty($privateHashes))
        {
            $result = self::enforceRateLimits($privateHashes, 0, 0);
            if(!$result['success'])
            {
                return $result;
            }
            $released = $result['count'];
        }

        return array(
            'success' => true,
            'publicLimited' => $publicLimited,
            'released' => $released,
            'skipped' => count($torrents) - $publicLimited - $released,
        );
    }

    private static function enforceRateLimits(array $hashes, $upBytes, $downBytes)
    {
        $req = new rXMLRPCRequest();
        $added = 0;
        foreach($hashes as $hash)
        {
            $req->addCommand(new rXMLRPCCommand('d.set_up_rate', array($hash, $upBytes)));
            $req->addCommand(new rXMLRPCCommand('d.set_down_rate', array($hash, $downBytes)));
            $added++;
        }

        if($added === 0)
        {
            return array('success' => true, 'count' => 0);
        }

        if(!$req->run())
        {
            return array(
                'success' => false,
                'error' => 'Unable to set rate limits through rTorrent',
            );
        }

        return array(
            'success' => true,
            'count' => count($hashes),
        );
    }

    private static function decodeRatio($raw)
    {
        if(is_array($raw))
        {
            $raw = reset($raw);
        }
        if(!is_numeric($raw))
        {
            return 0.0;
        }
        return ((float)$raw) / 1000.0;
    }

    private static function kibToBytes($value)
    {
        $value = (int)$value;
        if($value <= 0)
        {
            return 0;
        }
        return $value * 1024;
    }

    private static function shouldTreatAsPublic($hash, $isPrivateFlag, array $conf)
    {
        $forcedPatterns = isset($conf['forced_public_patterns']) ? $conf['forced_public_patterns'] : array();
        $privatePatterns = isset($conf['private_tracker_patterns']) ? $conf['private_tracker_patterns'] : array();

        $needsTrackers = !empty($forcedPatterns) || !empty($privatePatterns);
        $trackers = $needsTrackers ? self::getTrackersFor($hash) : array();

        if(!empty($forcedPatterns) && self::matchPatterns($trackers, $forcedPatterns))
        {
            return true;
        }

        if(!empty($privatePatterns) && self::matchPatterns($trackers, $privatePatterns))
        {
            return false;
        }

        if($isPrivateFlag)
        {
            return false;
        }

        return true;
    }

    private static function fetchTorrentRows(array $fields)
    {
        $fieldCount = count($fields);
        $attempts = array(
            array('command' => 'd.multicall2', 'args' => array_merge(array('main', ''), $fields)),
            array('command' => 'd.multicall', 'args' => array_merge(array('main'), $fields)),
        );

        foreach($attempts as $attempt)
        {
            $request = new rXMLRPCRequest(new rXMLRPCCommand($attempt['command'], $attempt['args']));
            if(!$request->run())
            {
                continue;
            }

            $rows = self::normalizeTorrentRows($request->val, $fieldCount);
            if($rows !== null)
            {
                return $rows;
            }
        }

        return null;
    }

    private static function normalizeTorrentRows($raw, $fieldCount)
    {
        $raw = self::normalizeXmlValue($raw);

        if(self::isEmptyMulticallResult($raw))
        {
            return array();
        }

        $candidates = array();

        if(is_array($raw))
        {
            $candidates[] = $raw;
            if(count($raw) === 1 && is_array($raw[0]))
            {
                $candidates[] = $raw[0];
            }
        }

        foreach($candidates as $candidate)
        {
            if(self::looksLikeRowSet($candidate, $fieldCount))
            {
                return self::trimRowSet($candidate, $fieldCount);
            }
        }

        $flattened = array();
        if(is_array($raw))
        {
            foreach($raw as $item)
            {
                if(is_array($item))
                {
                    foreach($item as $value)
                    {
                        $flattened[] = $value;
                    }
                }
                else
                {
                    $flattened[] = $item;
                }
            }
        }

        if(empty($flattened))
        {
            return array();
        }

        $rows = array_chunk($flattened, $fieldCount);
        $rows = array_filter($rows, function($row) use ($fieldCount) {
            return count($row) >= $fieldCount;
        });

        if(empty($rows))
        {
            return array();
        }

        return self::trimRowSet(array_values($rows), $fieldCount);
    }

    private static function isEmptyMulticallResult($raw)
    {
        if(empty($raw))
        {
            return true;
        }

        if(is_array($raw) && count($raw) === 1 && is_array($raw[0]) && empty($raw[0]))
        {
            return true;
        }

        return false;
    }

    private static function looksLikeRowSet($rows, $fieldCount)
    {
        if(!is_array($rows) || empty($rows))
        {
            return false;
        }

        foreach($rows as $row)
        {
            if(!is_array($row) || count($row) < $fieldCount)
            {
                return false;
            }
        }

        return true;
    }

    private static function trimRowSet(array $rows, $fieldCount)
    {
        $result = array();
        foreach($rows as $row)
        {
            $normalized = array();
            foreach(array_values($row) as $value)
            {
                $normalized[] = self::normalizeScalar($value);
            }
            $result[] = array_slice($normalized, 0, $fieldCount);
        }
        return $result;
    }

    private static function matchPatterns(array $trackers, array $patterns)
    {
        if(empty($trackers) || empty($patterns))
        {
            return false;
        }

        foreach($trackers as $tracker)
        {
            foreach($patterns as $pattern)
            {
                $match = @preg_match($pattern, $tracker);
                if($match === false)
                {
                    continue;
                }
                if($match === 1)
                {
                    return true;
                }
            }
        }

        return false;
    }

    private static function getTrackersFor($hash)
    {
        $req = new rXMLRPCRequest(new rXMLRPCCommand('t.multicall', array($hash, '', 't.url=')));
        if(!$req->run())
        {
            return array();
        }

        if(empty($req->val) || !is_array($req->val))
        {
            return array();
        }

        $urls = array();
        foreach($req->val[0] as $row)
        {
            if(!is_array($row) || empty($row[0]))
            {
                continue;
            }
            $host = self::extractHost($row[0]);
            if($host !== null)
            {
                $urls[] = $host;
            }
        }

        return $urls;
    }

    private static function extractHost($url)
    {
        $parts = @parse_url($url);
        if($parts === false)
        {
            return null;
        }
        if(isset($parts['host']))
        {
            return strtolower($parts['host']);
        }
        return null;
    }

    private static function normalizeXmlValue($value)
    {
        if(is_object($value))
        {
            if(method_exists($value, 'getVal'))
            {
                return self::normalizeXmlValue($value->getVal());
            }

            if(method_exists($value, 'getValue'))
            {
                return self::normalizeXmlValue($value->getValue());
            }
        }

        if(is_array($value))
        {
            if(isset($value[0]) && count($value) === 1)
            {
                return self::normalizeXmlValue($value[0]);
            }

            if(self::looksLikeTypedXmlValue($value))
            {
                return self::normalizeXmlValue($value[1]);
            }

            $normalized = array();
            foreach($value as $key => $item)
            {
                $normalized[$key] = self::normalizeXmlValue($item);
            }
            return $normalized;
        }

        return $value;
    }

    private static function normalizeScalar($value)
    {
        $value = self::normalizeXmlValue($value);

        if(is_array($value))
        {
            if(empty($value))
            {
                return null;
            }

            return self::normalizeScalar(reset($value));
        }

        return $value;
    }

    private static function looksLikeTypedXmlValue(array $value)
    {
        if(count($value) !== 2)
        {
            return false;
        }

        $type = $value[0];
        if(!is_string($type))
        {
            return false;
        }

        $valid = array('string', 'int', 'i4', 'i8', 'boolean', 'double', 'base64');
        return in_array($type, $valid, true) && array_key_exists(1, $value);
    }
}
