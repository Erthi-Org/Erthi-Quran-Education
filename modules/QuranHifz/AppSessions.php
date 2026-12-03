<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__ . '/Records.php';

function qhIsHttps(): bool
{
    return in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true);
}

final class QhAppSessions
{
    public const ACCESS_SECONDS = 28800;

    public function __construct(private PDO $db)
    {
    }

    private function query(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    private function stamp(int $person, int $role): ?string
    {
        if (!in_array($role, [QhRecords::ADMIN, QhRecords::TEACHER], true)) {
            return null;
        }
        $account = $this->query("SELECT p.passwordStrong, p.passwordStrongSalt, p.mfaSecret
            FROM gibbonPerson p WHERE p.gibbonPersonID=:person
              AND (p.gibbonRoleIDPrimary=:primaryRole OR FIND_IN_SET(LPAD(:memberRole, 3, '0'),p.gibbonRoleIDAll)>0)
              AND p.status='Full' AND p.canLogin='Y' AND p.passwordForceReset='N'
              AND (p.dateStart IS NULL OR p.dateStart<=CURRENT_DATE)
              AND (p.dateEnd IS NULL OR p.dateEnd>=CURRENT_DATE)
              AND EXISTS (SELECT 1 FROM gibbonModule m JOIN gibbonAction a ON a.gibbonModuleID=m.gibbonModuleID
                  JOIN gibbonPermission g ON g.gibbonActionID=a.gibbonActionID
                  WHERE m.name='QuranHifz' AND m.active='Y' AND a.name=:action AND g.gibbonRoleID=:role)",
            ['person'=>$person, 'primaryRole'=>$role, 'memberRole'=>$role,
                'action'=>QhRecords::ATTENDANCE_ACTION, 'role'=>$role])->fetch(PDO::FETCH_ASSOC);
        return $account ? hash('sha256', serialize($account)) : null;
    }

    public function pair(int $person, int $role): ?string
    {
        $stamp = $this->stamp($person, $role);
        if ($stamp === null) {
            return null;
        }
        $this->query('DELETE FROM qhAppSession WHERE expiresAt<=UTC_TIMESTAMP()');
        return $this->issue($person, $role, $stamp, 'pair', 300);
    }

    private function issue(int $person, int $role, string $stamp, string $kind, int $seconds): string
    {
        $token = bin2hex(random_bytes(24));
        $this->query("INSERT INTO qhAppSession (tokenHash,personID,roleID,securityStamp,kind,expiresAt)
            VALUES (:hash,:person,:role,:stamp,:kind,TIMESTAMPADD(SECOND,:seconds,UTC_TIMESTAMP()))",
            ['hash'=>hash('sha256',$token), 'person'=>$person, 'role'=>$role,
                'stamp'=>$stamp, 'kind'=>$kind, 'seconds'=>$seconds]);
        return $token;
    }

    private function lookup(string $token, string $kind, bool $lock = false): ?array
    {
        if (!preg_match('/\A[a-f0-9]{48}\z/D', $token)) {
            return null;
        }
        $sql = "SELECT * FROM qhAppSession WHERE tokenHash=:hash AND kind=:kind AND expiresAt>UTC_TIMESTAMP()";
        $record = $this->query($sql . ($lock ? ' FOR UPDATE' : ''),
            ['hash'=>hash('sha256',$token), 'kind'=>$kind])->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            return null;
        }
        $stamp = $this->stamp((int)$record['personID'], (int)$record['roleID']);
        return $stamp !== null && hash_equals($record['securityStamp'], $stamp) ? $record : null;
    }

    public function exchange(string $code): ?string
    {
        $this->db->beginTransaction();
        try {
            $record = $this->lookup($code, 'pair', true);
            if ($record === null) {
                $this->db->commit();
                return null;
            }
            $this->query('DELETE FROM qhAppSession WHERE tokenHash=:hash', ['hash'=>$record['tokenHash']]);
            $token = $this->issue((int)$record['personID'], (int)$record['roleID'],
                $record['securityStamp'], 'access', self::ACCESS_SECONDS);
            $this->db->commit();
            return $token;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function records(string $token): ?QhRecords
    {
        $record = $this->lookup($token, 'access');
        return $record ? new QhRecords($this->db, (int)$record['personID'], (int)$record['roleID']) : null;
    }

    public function revoke(string $token): void
    {
        $this->query("DELETE FROM qhAppSession WHERE tokenHash=:hash AND kind='access'", ['hash'=>hash('sha256',$token)]);
    }

    public function revokeAll(int $person): void
    {
        $this->query('DELETE FROM qhAppSession WHERE personID=:person', ['person'=>$person]);
    }
}
