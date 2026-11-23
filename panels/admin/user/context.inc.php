<?php
/**
 * What the account's frame (main.tpl.php) and its sections (<section>/main.tpl.php)
 * read: the user, the devices, the accounts a code may sign in, and the small
 * render helpers. Included at the top of each; $this is the panel that renders.
 *
 * @var \Systopic\System\Panels\Root\Admin\User\Panel $this
 */

use Systopic\System\Auth\Devices;
use Systopic\System\Auth\Portrait;
use Systopic\System\Auth\SignInCodes;
use Systopic\System\Auth\SignInGrant;
use Systopic\System\Queries\Devices\Devices as DeviceQuery;

$me = $this->me;
$ownDevices = $me ? DeviceQuery::ofUser($this->scope, (int) $me->id) : [];
$here = Devices::current();
$codesOn = SignInCodes::available();
$deviceCode = preg_replace('~[^0-9A-Za-z\-]~', '', (string) \http::posted('deviceCode', \http::get('deviceCode', '')));
$pending = ($codesOn && !$this->deviceAllowed && (!\http::ajax() || $this->action === 'checkDeviceCode') && $deviceCode !== '') ? SignInCodes::peekDeviceCode($deviceCode) : null;
$accounts = ($me && $codesOn) ? SignInGrant::accounts($this->scope, $me, $this) : [];
$accountsOf = [
	'self' => array_values(array_filter($accounts, static fn(array $account): bool => $account['self'])),
	'screen' => array_values(array_filter($accounts, static fn(array $account): bool => $account['screen'])),
	'person' => array_values(array_filter($accounts, static fn(array $account): bool => !$account['self'] && !$account['screen'])),
];
$when = static fn($time): string => \Systopic\System\Sys\LocalTime::format($time, \Systopic\System\Sys\LocalTime::DATETIME);
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES);
$devicesShown = array_slice($ownDevices, 0, 5);
$deviceRow = static function ($device, ?array $screen = null) use ($e, $when, $here, $me): void {
	include __DIR__ . '/deviceRow.tpl.php';
};
// The two directions: this device reads the code of the other one, or makes a code for it.
// With other accounts the widget chooses first, so one lightbox is enough for either way.
$createUrl = $this->href . 'createDeviceCode';
$pick = static function (string $kind, string $label, array $choices) use ($e, $createUrl): void {
	?>
	<form class="ajax deviceWays" data-feedback="parameters" method="put" action="<?= $e($createUrl) ?>">
		<input type="hidden" name="kind" value="<?= $e($kind) ?>">
        <?php if ($kind === 'self') { ?>
            <input type="hidden" name="account" value="<?= (int) ($choices[0]['id'] ?? 0) ?>">
        <?php } else { ?>
            <input type="hidden" name="account" value="">
        <?php } ?>
		<div class="deviceWaysActions">
			<button type="button" class="button" <?= $kind !== 'self' ? 'disabled' : '' ?> data-open-box=".scanCodeBox.kind<?= ucfirst($kind) ?>"><i class="cmsIcon cmsIcon-object-scan"></i> Scan code</button>
			<button class="button submit" type="button" <?= $kind !== 'self' ? 'disabled' : '' ?> data-open-box=".addDeviceBox.kind<?= ucfirst($kind) ?>"><i class="cmsIcon cmsIcon-qrcode"></i> Create code</button>
		</div>
	</form>
	<?php
};

$accountChoices = static function (string $kind, array $choices) use ($e): void { ?>
    <input type="search" data-account-search aria-label="<?= $kind === 'screen' ? 'Search screens' : 'Search people' ?>" placeholder="<?= $kind === 'screen' ? 'Search screens' : 'Search people' ?>" autocomplete="off">
    <div class="cmsChoices accountChoices" role="group" aria-label="<?= $kind === 'screen' ? 'Screens' : 'People' ?>">
    <?php foreach ($choices as $account) { ?>
        <button type="button" class="cmsChoice" data-account-choice="<?= (int) $account['id'] ?>" data-account-label="<?= $e($account['label']) ?>" aria-pressed="false"><img class="userListAvatar" alt="" loading="lazy" src="<?= $e(Portrait::src((int) $account['id'], $account['email'] ?? null, $kind === 'screen')) ?>"><span><b><?= $e($account['label']) ?></b></span></button>
    <?php } ?>
    </div>
    <p class="tagsHint" data-account-empty hidden>No accounts found. Try another name.</p>
<?php };

$portrait = $me ? Portrait::src((int) $me->id, $me->email, $me->type === \Systopic\System\Tables\Users\Model::SCREEN) : '';
$field = static fn(string $label, string $type, string $action, ?string $value, string $caps = 'on'): string
	=> "<label class='field'><span>$label</span><input type='$type' autocapitalize='$caps' name='value' data-on_blur='$action' value='{$e($value)}' autocomplete='off' data-1p-ignore data-lpignore='true' readonly onpointerdown='this.readOnly=false' onkeydown='this.readOnly=false' spellcheck='off'></label>";
$preview = $this->fakeRoles;
