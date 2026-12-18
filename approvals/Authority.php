<?php
declare(strict_types=1);

namespace Systopic\System\Approvals;

use DomainException;
use PDO;

/** One signed trust store per project. */
final class Authority
{
    private PDO $db;
    private bool $changing = false;

    // Keep the latest signed state outside SQLite. Replacing the whole database
    // with an older copy must not restore a revoked device or invitation.
    private function trustState(): string
    {
        $state = [];
        foreach (['people'=>'actor','devices'=>'id'] as $table=>$order) {
            $state[$table] = $this->db->query("SELECT * FROM $table ORDER BY $order")->fetchAll(PDO::FETCH_ASSOC);
        }
        return json_encode($state, JSON_THROW_ON_ERROR);
    }

    private function seal(string $name, string $value): void
    {
        $key = file_get_contents($this->dir.'/sign.key');
        $signature = sodium_crypto_sign_detached("fluxo-$name-v1\n".$value, $key);
        $path = $this->dir.'/'.$name.'.sig';
        $tmp = $path.'.'.bin2hex(random_bytes(12));
        if (file_put_contents($tmp, $signature)!==strlen($signature) || !rename($tmp,$path)) {
            throw new \RuntimeException('Cannot persist trust state.');
        }
    }

    private function verify(string $name, string $value): void
    {
        $file = $this->dir.'/'.$name.'.sig';
        $sig = is_file($file) ? file_get_contents($file) : '';
        $key = sodium_crypto_sign_publickey_from_secretkey(file_get_contents($this->dir.'/sign.key'));
        if (strlen($sig)!==SODIUM_CRYPTO_SIGN_BYTES ||
            !sodium_crypto_sign_verify_detached($sig, "fluxo-$name-v1\n".$value, $key)) {
            throw new DomainException('Unverified trust state. Contact the installation administrator.');
        }
    }

    /** Called only after WebAuthn and the non-exportable browser key have both been verified. */
    public static function activate(Installation $setup, int $actor, string $ticket, string $secret,
        string $label, string $credential, string $public, string $binding): array
    {
        $setup->verify($actor,$ticket,$secret);
        $root=$setup->project;
        $dir=$root.'/.authority.approvals';
        $tmp=$root.'/.authority.init-'.bin2hex(random_bytes(16));
        if (!mkdir($tmp,0700)) throw new DomainException();
        try {
            $pair=sodium_crypto_sign_keypair();
            $key=bin2hex(sodium_crypto_sign_publickey($pair));
            foreach (['sign.key'=>sodium_crypto_sign_secretkey($pair),'public.key'=>$key,'url'=>$setup->url,
                'rights.json'=>json_encode([$actor=>array_keys(self::PERMISSIONS)],JSON_THROW_ON_ERROR),
                'contacts.json'=>json_encode([$actor=>$setup->email],JSON_THROW_ON_ERROR)] as $file=>$value) {
                if (file_put_contents($tmp.'/'.$file,$value)!==strlen($value)) throw new DomainException();
            }
            $store=new self($tmp);
            $store->seal('trust',$store->trustState());
            $store->seal('rights',file_get_contents($tmp.'/rights.json'));
            $id=$store->enroll($actor,$label,$credential,$public,$binding);
            $store->transaction(function () use ($store,$actor,$id) {
                $store->query("UPDATE devices SET status='active' WHERE actor=? AND id=?",[$actor,$id]);
                $store->audit($actor,$id,'activate',$id,'ok');
            });
            unset($store);
            $setup->verify($actor,$ticket,$secret);
            // Exclusive marker prevents two concurrent first registrations. A failed
            // publication leaves the project locked for operator recovery.
            $marker=fopen($root.'/config/approvals.required','xb');
            if (!$marker) throw new DomainException();
            fclose($marker);
            if (file_exists($dir) || !rename($tmp,$dir)) throw new DomainException();
            @unlink($root.'/config/approvals.setup.json');
            return ['id'=>$id,'publicKey'=>$key];
        } finally {
            if (is_dir($tmp)) {
                foreach (glob($tmp.'/*') as $path) unlink($path);
                rmdir($tmp);
            }
        }
    }

    public function initializeTrust(): void
    {
        if (PHP_SAPI!=='cli' || file_exists($this->dir.'/trust.sig') ||
            $this->trustState()!=='{"people":[],"devices":[]}') throw new DomainException('Fresh installation required.');
        $this->seal('trust',$this->trustState());
        $this->signRights();
    }

    public function signRights(): void
    {
        if (PHP_SAPI!=='cli') throw new DomainException();
        $this->verify('trust',$this->trustState());
        $value = file_get_contents($this->dir.'/rights.json');
        $roles = json_decode($value,true,4,JSON_THROW_ON_ERROR);
        if (!is_array($roles)) throw new DomainException();
        foreach ($roles as $actor=>$actions) {
            if (!is_int($actor) || $actor<1 || !is_array($actions) || !array_is_list($actions)
                || array_filter($actions,static fn($r)=>!is_string($r))) throw new DomainException();
        }
        $this->seal('rights',$value);
    }

    private function checkTrust(): void
    {
        if (!$this->changing) $this->verify('trust',$this->trustState());
    }

    public function __construct(private string $dir)
    {
        $this->db = new PDO('sqlite:' . $dir . '/authority.db', null, null, [PDO::ATTR_TIMEOUT => 3]);
        $this->db->exec('CREATE TABLE IF NOT EXISTS devices (
          id TEXT PRIMARY KEY, actor INTEGER, label TEXT, credential TEXT UNIQUE, public TEXT, binding TEXT UNIQUE,
          status TEXT, expires INTEGER);
          CREATE TABLE IF NOT EXISTS requests (
          id TEXT PRIMARY KEY, actor INTEGER, body TEXT, expires INTEGER, signature TEXT);
          CREATE TABLE IF NOT EXISTS people (actor INTEGER PRIMARY KEY, id TEXT UNIQUE, email TEXT, roles TEXT, status TEXT, expires INTEGER);
          CREATE TABLE IF NOT EXISTS notices (ts INTEGER, email TEXT, event TEXT);
          CREATE TABLE IF NOT EXISTS audit (
          ts INTEGER, actor INTEGER, device TEXT, operation TEXT, reference TEXT, result TEXT)');
    }

    private function query(string $sql, array $params = []): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    public function audit(int $actor, string $device, string $op, string $ref, string $result): void
    {
        $this->query('INSERT INTO audit VALUES(?,?,?,?,?,?)', [time(), $actor, $device, $op, $ref, $result]);
    }

    public function recoverOffice(int $actor): void
    {
        if (PHP_SAPI!=='cli' || $actor<1 || !isset($this->office()[$actor])) throw new DomainException();
        $this->transaction(function () use ($actor) {
            $this->query("UPDATE devices SET status='revoked' WHERE actor=?",[$actor]);
            $this->query('DELETE FROM requests WHERE actor=?',[$actor]);
            $this->audit($actor,'office','reset','','ok');
        });
    }

    public function log(): array
    {
        return $this->query('SELECT * FROM audit ORDER BY rowid DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Office assignments remain independent of CMS accounts and delegated rights. */
    private function office(): array
    {
        $this->checkTrust();
        $value = file_get_contents($this->dir.'/rights.json');
        $this->verify('rights',$value);
        $rights = json_decode($value,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($rights)) throw new DomainException();
        // Local setup issued one ordered, signed full-access list before pointer controls existed.
        // Match only this historic snapshot. Never infer permissions for delegated roles.
        if (count($rights) === 1 && basename($this->dir) === '.authority.approvals'
            && is_file(dirname($this->dir).'/config/approvals.required')) {
            $actor = array_key_first($rights);
            $previous = array_values(array_diff(array_keys(self::PERMISSIONS), ['pointerOn','pointerOff']));
            $signedAt = filemtime($this->dir.'/rights.sig');
            // A re-signed list after the pointer release can omit both actions deliberately.
            if ($signedAt !== false && $signedAt < 1797534406 && $rights[$actor] === $previous) {
                $rights[$actor][] = 'pointerOn';
                $rights[$actor][] = 'pointerOff';
            }
        }
        return $rights;
    }

    private function actions(int $actor): array
    {
        $office = $this->office();
        if (array_key_exists($actor,$office)) return $office[$actor];
        if (!array_filter($office,static fn($r)=>in_array('trust.manage',$r,true))) return [];
        $roles = $this->query("SELECT roles FROM people WHERE actor=? AND status='active'",[$actor])->fetchColumn();
        return $roles ? json_decode($roles,true,4,JSON_THROW_ON_ERROR) : [];
    }

    public function allowed(int $actor, ?string $action = null): void
    {
        $actions = $this->actions($actor);
        if (!$actions || ($action !== null && !in_array($action,$actions,true))) throw new DomainException();
    }

    public function canEnroll(int $actor): void
    {
        if ($this->actions($actor)) return;
        if (array_key_exists($actor,$this->office()) ||
            !$this->query("SELECT 1 FROM people WHERE actor=? AND status='pending' AND expires>?",[$actor,time()])->fetchColumn())
            throw new DomainException();
    }

    private function people(int $actor): array
    {
        $rights = $this->actions($actor);
        if (!in_array('trust.manage',$rights,true)) return [];
        $people = $this->query("SELECT actor,email,status,roles,id,expires FROM people ORDER BY rowid DESC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($people as &$person) {
            $person['roles'] = json_decode($person['roles'],true,4,JSON_THROW_ON_ERROR);
            if ($person['status']==='pending' && $person['expires']<=time()) $person['status']='expired';
            if ($person['status']==='pending') {
                $person['devices']=$this->query("SELECT substr(id,1,24) AS id,label,expires FROM devices WHERE actor=? AND status='pending' AND expires>?",
                    [$person['actor'],time()])->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        return ['people'=>$people,'delegable'=>array_values(array_intersect(array_keys(self::PERMISSIONS),$rights))];
    }

    public const PERMISSIONS = [
        'trust.manage'=>'Manage trusted people',
        'users.addUser'=>'Create a user',
        'users.hijackUser'=>'Sign in as another user',
        'users.updateUserEmail'=>'Change a user’s email address',
        'users.revokeDevice'=>'Revoke a sign-in device',
        'users.clearSignIns'=>'Clear sign-in history',
        'users.makeSuperuser'=>'Grant administrator access',
        'users.revokeSuperuser'=>'Remove administrator access',
        'users.removeUser'=>'Remove a user',
        'users.blockUser'=>'Block a user',
        'users.unblockUser'=>'Unblock a user',
        'users.inviteMail'=>'Send an invitation',
        'users.createDeviceCode'=>'Create a sign-in code',
        'users.approveDeviceCode'=>'Approve a sign-in code',
        'users.addRoleToUser'=>'Assign a role',
        'users.removeRoleFromUser'=>'Remove an assigned role',
        'roles.addRole'=>'Create a role',
        'roles.removeRole'=>'Delete a role',
        'roles.updateRoleKey'=>'Change a role key',
        'groups.addGroup'=>'Create a group',
        'groups.removeGroup'=>'Delete a group',
        'groups.addReadRoleToGroup'=>'Grant read access',
        'groups.removeReadRoleFromGroup'=>'Revoke read access',
        'groups.addWriteRoleToGroup'=>'Grant write access',
        'groups.removeWriteRoleFromGroup'=>'Revoke write access',
        'access.panel'=>'Change panel permissions',
        'access.content'=>'Change page or media permissions',
        'settings.change'=>'Change project settings',
        'settings.maintenance'=>'Change scheduled maintenance or run cleanup',
        'pages.site'=>'Change site or domain settings',
        'pages.redirect'=>'Change a page redirect',
        'pages.live'=>'Edit published content',
        'pages.schedule'=>'Change the publication schedule',
        'media.change'=>'Change a media source or delete a file',
        'pages.deletePage'=>'Move a page to trash',
        'pages.deleteNode'=>'Delete permanently',
        'pages.emptyTrash'=>'Empty trash',
        'pages.removeSite'=>'Remove a site',
        'pages.publish'=>'Publish a page',
        'pages.unpublish'=>'Unpublish a page',
        'pages.publishAll'=>'Publish a page and its children',
        'pages.unPublishAll'=>'Unpublish a page and its children',
        'backup.create'=>'Create a backup',
        'backup.restore'=>'Restore a backup',
        'backup.remove'=>'Delete a backup',
        'backup.download'=>'Download a backup',
        'database.apply'=>'Change the database structure',
        'database.removeOrphan'=>'Remove an unused table or column',
        'assets.publishAll'=>'Publish all site assets',
        'assets.clearAll'=>'Clear site assets',
        'media.policy'=>'Change permitted media types',
        'signage.command'=>'Send a device command',
        'signage.manage'=>'Manage SERVER or PLAYER access',
        'signage.remove'=>'Remove a signage device',
        'reload'=>'Reload page',
        'play'=>'Start playback',
        'screenshot'=>'Take screenshot',
        'startDemo'=>'Start demo',
        'endDemo'=>'End demo',
        'pointerOn'=>'Show mouse pointer',
        'pointerOff'=>'Hide mouse pointer',
        'scrollOn'=>'Allow scrolling',
        'scrollOff'=>'Disable scrolling',
        'label'=>'Change device name',
        'display'=>'Change display settings',
        'deliver'=>'Deliver content',
        'publish'=>'Publish content'
    ];

    private function manage(int $actor, string $op, string $ref): void
    {
        $this->allowed($actor,'trust.manage');
        if ($op==='invite') {
            $data=json_decode($ref,true,4,JSON_THROW_ON_ERROR);
            $who=$data['actor'];
            $roles=$data['roles'];
            if (!is_int($who) || $who<1 || $who===$actor || array_key_exists($who,$this->office())
                || !is_string($data['email']) || strlen($data['email'])>254 || !filter_var($data['email'],FILTER_VALIDATE_EMAIL)
                || !is_array($roles) || !$roles || !array_is_list($roles) || count($roles)>count(self::PERMISSIONS)
                || array_filter($roles,static fn($r)=>!is_string($r))
                || array_diff($roles,array_keys(self::PERMISSIONS)) || array_diff($roles,$this->actions($actor))
                || $this->query("SELECT 1 FROM people WHERE actor=? AND (status='active' OR (status='pending' AND expires>?))",[$who,time()])->fetchColumn()
                || $this->query("SELECT 1 FROM devices WHERE actor=? AND status='active'",[$who])->fetchColumn()) throw new DomainException();
            $this->query("DELETE FROM devices WHERE actor=? AND status='pending'",[$who]);
            $this->query("INSERT OR REPLACE INTO people VALUES(?,?,?,?,'pending',?)",
                [$who,bin2hex(random_bytes(16)),$data['email'],json_encode($roles,JSON_THROW_ON_ERROR),time()+86400]);
            $this->notify($data['email'],'invited');
            return;
        }
        $parts=explode('/',$ref);
        $person=$this->query('SELECT * FROM people WHERE id=?',[$parts[0]])->fetch(PDO::FETCH_ASSOC);
        if (!$person || $person['actor']===$actor || array_key_exists($person['actor'],$this->office())) throw new DomainException();
        $who=$person['actor'];
        $roles=json_decode($person['roles'],true,4,JSON_THROW_ON_ERROR);
        if (array_diff($roles,$this->actions($actor))) throw new DomainException();
        if ($op==='declineInvitedBrowser') {
            if ($person['status']!=='pending' || $person['expires']<=time() || count($parts)!==2) throw new DomainException();
            $this->declineBrowser($who,$parts[1]);
            return;
        }
        if ($op==='accept') {
            if ($person['status']!=='pending' || $person['expires']<=time() || count($parts)!==2
                || array_diff($roles,array_keys(self::PERMISSIONS))) throw new DomainException();
            $q=$this->query("UPDATE devices SET status='active' WHERE actor=? AND id=? AND status='pending' AND expires>?",[$who,$parts[1],time()]);
            if ($q->rowCount()!==1) throw new DomainException();
            $this->query("DELETE FROM devices WHERE actor=? AND status='pending'",[$who]);
            $this->query("UPDATE people SET status='active' WHERE actor=?",[$who]);
        } else {
            if ($person['status']==='revoked') throw new DomainException();
            $this->query("UPDATE people SET status='revoked' WHERE actor=?",[$who]);
            $this->query("UPDATE devices SET status='revoked' WHERE actor=?",[$who]);
            $this->query("DELETE FROM requests WHERE actor=?",[$who]);
        }
        $this->notify($person['email'],$op==='accept'?'approved':'revoked');
    }

    private function declineBrowser(int $actor, string $prefix): void
    {
        // Only the displayed prefix is available before verification. Fail on ambiguity.
        if (!preg_match('/^[0-9a-f]{24}$/D',$prefix)) throw new DomainException();
        $q = $this->query("UPDATE devices SET status='declined' WHERE actor=? AND substr(id,1,24)=?
            AND status='pending' AND expires>?",[$actor,$prefix,time()]);
        if ($q->rowCount()!==1) throw new DomainException('Expired or already processed.');
    }

    private function notify(string $email,string $event): void
    {
        if ($event==='review' && $this->query("SELECT 1 FROM notices WHERE email=? AND event='review' AND ts>?",[$email,time()-60])->fetchColumn()) return;
        $this->query('INSERT INTO notices VALUES(?,?,?)',[time(),$email,$event]);
    }

    /** Dedicated CLI worker. Never send secrets or approval links by email. */
    public function dispatch(callable $send): void
    {
        if (PHP_SAPI!=='cli') throw new DomainException();
        foreach ($this->query('SELECT rowid,* FROM notices ORDER BY rowid LIMIT 100')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['ts'] < time()-86400 || $send($row['email'],$row['event']))
                $this->query('DELETE FROM notices WHERE rowid=?',[$row['rowid']]);
        }
    }

    private function notifyManagers(): void
    {
        $contacts = is_file($this->dir.'/contacts.json') ?
            json_decode(file_get_contents($this->dir.'/contacts.json'),true,4,JSON_THROW_ON_ERROR) : [];
        foreach ($this->query("SELECT actor,email FROM people WHERE status='active'") as $row)
            $contacts[$row['actor']]=$row['email'];
        foreach ($contacts as $id=>$email) {
            if (filter_var($email,FILTER_VALIDATE_EMAIL) && in_array('trust.manage',$this->actions((int)$id),true))
                $this->notify($email,'review');
        }
    }

    public function device(int $actor, string $id): array
    {
        $this->checkTrust();
        $row = $this->query("SELECT * FROM devices WHERE actor=? AND id=? AND status='active'", [$actor,$id])->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Device not approved.');
        $row['credential']=explode('~',$row['credential'],2)[0];
        return $row;
    }

    public function enroll(int $actor, string $label, string $credential, string $public, string $binding): string
    {
        if ($actor < 1 || !preg_match('/^[\pL\pN .·_-]{1,48}$/uD', $label)) throw new DomainException('Check device name.');
        $id = bin2hex(random_bytes(16));
        return $this->transaction(function () use ($id,$actor,$label,$credential,$public,$binding) {
            $this->canEnroll($actor);
            $this->query("DELETE FROM devices WHERE status IN ('pending','declined') AND expires<=?", [time()]);
            if ($this->query("SELECT COUNT(*) FROM devices WHERE actor=? AND status='pending'",[$actor])->fetchColumn() >= 5)
                throw new DomainException('Too many pending devices.');
            // A synced passkey may be used on another browser of the same person.
            // Each binding still has its own pending ID, approval and revocation.
            if (str_contains($credential,'~')) throw new DomainException();
            $existing=$this->query("SELECT actor,public FROM devices WHERE credential=? OR instr(credential,?)=1",
                [$credential,$credential.'~'])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($existing as $prior) {
                if ((int)$prior['actor']!==$actor || !hash_equals($prior['public'],$public)) throw new DomainException();
            }
            if ($existing) $credential.='~'.$id;
            $this->query("INSERT INTO devices VALUES(?,?,?,?,?,?,'pending',?)",
                [$id,$actor,$label,$credential,$public,$binding,time()+300]);
            if (!$this->actions($actor)) $this->notifyManagers();
            $this->audit($actor,$id,'enroll',$id,'pending');
            return $id;
        });
    }

    private function transaction(callable $work): mixed
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $before = $this->trustState();
            $this->verify('trust',$before);
            $this->changing = true;
            $result = $work();
            $after = $this->trustState();
            if ($before !== $after) $this->seal('trust',$after);
            $this->db->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        } finally {
            $this->changing = false;
        }
    }

    /** A browser proof can check its own registration, never unlock the list. */
    public function browserStatus(int $actor, string $id, callable $verifyBinding): array
    {
        $this->checkTrust();
        $device = $this->query("SELECT binding,status,expires FROM devices WHERE actor=? AND id=? AND status IN ('pending','active','declined')",
            [$actor,$id])->fetch(PDO::FETCH_ASSOC);
        if (!$device) throw new DomainException();
        $verifyBinding($device['binding']);
        $now = time();
        if ($device['status']==='declined') return ['declined'=>true];
        if ($device['status']==='pending') {
            $this->canEnroll($actor);
            return ['remaining'=>max(0,$device['expires']-$now)];
        }
        $rights = $this->actions($actor);
        if (!$rights) throw new DomainException();
        // Mirror listFor. An invitation alone has nothing to review until a browser registers.
        $pending = $this->query("SELECT 1 FROM requests WHERE actor=? AND expires>? AND signature IS NULL
            UNION ALL SELECT 1 FROM devices WHERE actor=? AND status='pending' AND expires>? LIMIT 1",
            [$actor,$now,$actor,$now])->fetchColumn();
        if (!$pending && in_array('trust.manage',$rights,true)) {
            $invites = $this->query("SELECT DISTINCT p.roles FROM people p JOIN devices d ON d.actor=p.actor
                WHERE p.status='pending' AND p.expires>? AND d.status='pending' AND d.expires>?",[$now,$now]);
            $delegable = array_intersect(array_keys(self::PERMISSIONS),$rights);
            while (($roles = $invites->fetchColumn())!==false) {
                if (!array_diff(json_decode($roles,true,4,JSON_THROW_ON_ERROR),$delegable)) {
                    $pending = true;
                    break;
                }
            }
        }
        return ['pending'=>(bool)$pending];
    }

    public function listFor(int $actor, string $id): array
    {
        $this->device($actor,$id);
        return $this->people($actor) + [
            'labels'=>self::PERMISSIONS,
            'devices'=>$this->query("SELECT CASE WHEN status='pending' THEN substr(id,1,24) ELSE id END AS id,label,status,expires FROM devices WHERE actor=? AND
                (status='active' OR (status='pending' AND expires>?))", [$actor,time()])->fetchAll(PDO::FETCH_ASSOC),
            'requests'=>$this->query('SELECT id,body,expires FROM requests WHERE actor=? AND expires>? AND signature IS NULL',
                [$actor,time()])->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /** Both the built-in and the separately hosted UI accept the same signed messages. */
    private static function serverSetting(mixed $params): bool
    {
        if (!is_array($params) || ($params['role'] ?? '') !== 'SERVER') return false;
        $fields = match ($params['operation'] ?? '') {
            'Disable remote control', 'Remove and disconnect SERVER' => [],
            'Remove and disconnect PLAYER' => ['player', 'fingerprint'],
            'End extended maintenance' => ['player', 'window'],
            'Save SERVER name', 'Remove feed' => ['name'],
            'Save feed' => ['name', 'url', 'minutes'],
            'Set PLAYER website' => ['player', 'url', 'hosts', 'fingerprint'],
            'Remove PLAYER website' => ['player'],
            'Revoke internet access' => ['instance', 'address'],
            default => null,
        };
        if ($fields === null || count($params) !== count($fields)+2) return false;
        foreach ($fields as $field) {
            $value = $params[$field] ?? null;
            if ($field === 'minutes') {
                if (!is_int($value) || $value < 5 || $value > 1440) return false;
                continue;
            }
            if (!is_string($value) || !match ($field) {
                'player' => preg_match('/^[0-9]{4}$/D', $value),
                'window' => preg_match('/^[a-f0-9]{32}$/D', $value),
                'instance', 'fingerprint' => preg_match('/^[a-f0-9]{64}$/D', $value),
                'address' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4),
                'name' => $params['operation'] === 'Save SERVER name' ? preg_match('/^.{0,80}$/uD', $value)
                    : ($value !== 'policy' && preg_match('/^[a-z][a-z0-9-]{0,31}$/D', $value)),
                'url' => strlen($value) <= 1024 && preg_match('~^https://[a-z0-9.-]+(?::443)?(?:/[^#\s]*)?$~iD', $value),
                'hosts' => strlen($value) <= 768 && preg_match('/^[a-z0-9 .-]*$/iD', $value),
            }) return false;
        }
        return true;
    }

    private static function order(string $body): array
    {
        if (strlen($body)>4096) throw new DomainException();
        $order=json_decode($body,true,12,JSON_THROW_ON_ERROR);
        $purpose=$order['purpose']??null;
        $action=$order['action']??null;
        $duration=match ($purpose) {
            'signage.maintenance'=>40,
            'system.action','signage.publication'=>120,
            default=>throw new DomainException(),
        };
        $now=time();
        if (!is_int($order['actor']??null) || $order['actor']<1 || !is_string($action)
            || !isset(self::PERMISSIONS[$action]) || $action==='trust.manage'
            || !is_string($order['id']??null) || !preg_match('/^[a-f0-9]{32}$/D',$order['id'])
            || !is_int($order['issued']??null) || !is_int($order['expires']??null)
            || $order['issued']>$now+5 || $order['expires']<=$now || $order['expires']<=$order['issued']
            || $order['expires']-$order['issued']>$duration
            || json_encode($order,JSON_THROW_ON_ERROR|JSON_FORCE_OBJECT)!==$body) throw new DomainException();

        $fields=['actor','issued','expires','purpose','target','action','id'];
        $hex=static fn($value)=>is_string($value) && preg_match('/^[a-f0-9]{64}$/D',$value);
        if ($purpose==='system.action') {
            if (!str_contains($action,'.') || !is_array($order['target']??null)) throw new DomainException();
        } else {
            $fields[]='server';
            if (!is_int($order['server']??null) || $order['server']<1 || !$hex($order['target']??null)) throw new DomainException();
            if ($purpose==='signage.publication') {
                array_push($fields,'version','contentHash');
                if (array_key_exists('serverName',$order)) {
                    if (!is_string($order['serverName']) || mb_strlen($order['serverName'])>64) throw new DomainException();
                    $fields[]='serverName';
                }
                if (!in_array($action,['publish','deliver'],true) || !is_int($order['version']??null)
                    || $order['version']<1 || !$hex($order['contentHash']??null)) throw new DomainException();
            } else {
                array_push($fields,'device','grant','parameters');
                $params = $order['parameters'] ?? null;
                $removal = in_array($params['operation'] ?? null, ['Remove and disconnect SERVER','Remove and disconnect PLAYER'], true);
                if (($action === 'signage.remove') !== $removal || ($removal && !self::serverSetting($params))) throw new DomainException();
                if ($action === 'signage.manage' && !self::serverSetting($params)) {
                    if (!is_array($params) || count($params) !== 5 || !$hex($params['instance'] ?? null)
                        || !in_array($params['role'] ?? null, ['SERVER','PLAYER'], true)
                        || !(in_array($params['operation'] ?? null, ['Allow USB input','Block USB input'], true)
                            || ($params['role'] === 'PLAYER' && ($params['port'] ?? null) === '6-1'
                                && ($params['model'] ?? null) === '1a40:0201'
                                && in_array($params['operation'] ?? null,['Allow PLAYER USB hub','Block PLAYER USB hub'],true)))
                        || !is_string($params['port'] ?? null) || strlen($params['port']) > 24
                        || !preg_match('/^[0-9]+-[0-9]+(?:[.][0-9]+)*$/D', $params['port'])
                        || !is_string($params['model'] ?? null) || !preg_match('/^[0-9a-f]{4}:[0-9a-f]{4}$/D', $params['model'])) throw new DomainException();
                }
                if ((str_contains($action,'.') && !in_array($action, ['signage.manage','signage.remove'], true)) || in_array($action,['publish','deliver'],true)
                    || !is_string($order['device']??null) || !preg_match('/^[0-9]{4}$/D',$order['device'])
                    || !is_string($order['grant']??null) || !preg_match('/^[a-f0-9]{32}$/D',$order['grant'])
                    || !is_array($order['parameters']??null)) throw new DomainException();
            }
        }
        if (array_diff(array_keys($order),$fields)) throw new DomainException();
        $check=static function (array $map) use (&$check) {
            foreach ($map as $name=>$value) {
                if (preg_match('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u',(string)$name)
                    || (is_string($value) && preg_match('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u',$value))) throw new DomainException();
                if (is_array($value)) $check($value);
            }
        };
        $check($order);
        return $order;
    }

    public function request(string $body): string
    {
        $order=self::order($body);
        $actor=$order['actor'];
        $expires=$order['expires'];
        $now=time();
        $id=hash('sha256',$body);
        $this->allowed($actor,$order['action']);
        $this->query('DELETE FROM requests WHERE expires<?', [$now-300]);
        $this->query('INSERT INTO requests VALUES(?,?,?,?,NULL)', [$id,$actor,$body,$expires]);
        $this->audit($actor,'','request.'.$order['action'],$id,'pending');
        return $id;
    }

    public function result(string $id): array
    {
        $signature=$this->signature($id);
        $decision=$signature===null ? $this->query(
            "SELECT operation FROM audit WHERE reference=? AND operation IN ('deny','cancelPublication') AND result='ok' AND ts>? LIMIT 1",
            [$id,time()-120])->fetchColumn() : false;
        $declined=(bool)$decision;
        return compact('signature','declined') + ($decision==='cancelPublication' ? ['cancelled'=>true] : []);
    }

    public function signature(string $id): ?string
    {
        $row = $this->query("SELECT r.actor,r.body,r.signature FROM requests r
            JOIN audit a ON a.reference=r.id AND a.operation='sign' AND a.result='ok'
            JOIN devices d ON d.id=a.device AND d.actor=r.actor AND d.status='active'
            WHERE r.id=? AND r.expires>?",[$id,time()])->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $order=self::order($row['body']);
        if ($order['actor']!==$row['actor'] || !hash_equals(hash('sha256',$row['body']),$id)) return null;
        $this->allowed($row['actor'],$order['action']);
        return $row['signature'];
    }

    public function pendingBody(int $actor,string $ref): string
    {
        $body = $this->query('SELECT body FROM requests WHERE actor=? AND id=? AND expires>? AND signature IS NULL',
            [$actor,$ref,time()])->fetchColumn();
        if (!$body || !hash_equals(hash('sha256',$body),$ref)) throw new DomainException('Request expired.');
        $order=self::order($body);
        if ($order['actor']!==$actor) throw new DomainException();
        $this->allowed($actor,$order['action']);
        return $body;
    }

    /** Caller checks the device signature and, unless browser proof alone is authorised, WebAuthn. */
    public function decide(int $actor, string $by, string $op, string $ref): void
    {
        $this->transaction(function () use ($actor,$by,$op,$ref) {
            $this->allowed($actor);
            if ($by === 'office' && PHP_SAPI === 'cli') {
                if (!isset($this->office()[$actor]) || $op !== 'approve' || $this->query("SELECT 1 FROM devices WHERE actor=? AND status='active'",[$actor])->fetchColumn()) {
                    throw new DomainException('Only the first device can be enrolled here.');
                }
            } else {
                $this->device($actor,$by);
            }
            if ($op==='declineBrowser' || in_array($op,['invite','accept','withdraw','declineInvitedBrowser'],true)) {
                if ($op==='declineBrowser') $this->declineBrowser($actor,$ref);
                else $this->manage($actor,$op,$ref);
                $this->audit($actor,$by,$op,$ref,'ok');
                return;
            }
            if ($op === 'approve') {
                $q = $this->query("UPDATE devices SET status='active' WHERE actor=? AND id=? AND status='pending' AND expires>?",[$actor,$ref,time()]);
            } elseif ($op === 'revoke' && $by !== $ref) {
                $q = $this->query("UPDATE devices SET status='revoked' WHERE actor=? AND id=? AND status='active'",[$actor,$ref]);
            } elseif ($op === 'sign') {
                $body=$this->pendingBody($actor,$ref);
                $sig = sodium_crypto_sign_detached("fluxo-approval-v1\n".$body, file_get_contents($this->dir.'/sign.key'));
                $q = $this->query('UPDATE requests SET signature=? WHERE id=? AND expires>? AND signature IS NULL',[bin2hex($sig),$ref,time()]);
            } elseif ($op === 'deny' || $op === 'cancelPublication') {
                if ($op === 'cancelPublication') {
                    $order=self::order($this->pendingBody($actor,$ref));
                    if ($order['purpose']!=='signage.publication') throw new DomainException();
                }
                $q = $this->query('DELETE FROM requests WHERE actor=? AND id=? AND signature IS NULL',[$actor,$ref]);
            } else {
                throw new DomainException('Unknown operation.');
            }
            if ($q->rowCount() !== 1) throw new DomainException('Expired or already processed.');
            $this->audit($actor,$by,$op,$ref,'ok');
        });
    }
}
