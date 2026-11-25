<?php

/**
 * Also the actions of the pages below auth/ (their actions.php includes this
 * one): $this is the page then. The card, its form and its state are auth's.
 *
 * A form posts to its own page. What went through goes on to the next page
 * by redirect - and draws nothing here (`$renderStyle = 'none'`), so its
 * message is still in the session for that page. What failed stays, with
 * its message (refuse()). Only the answer to a sign-in has no address of its
 * own (signedIn, passkeySetup): a signed-in visitor of auth/ is sent on.
 *
 * @var \Systopic\System\Panels\Root\Auth\Panel $this
 */

use Systopic\System\Auth\DeviceCode;
use Systopic\System\Auth\SignInCodes;
use Systopic\System\Auth\SignInLog;
use Systopic\System\Queries\UserLookup\UserLookup;
use Systopic\System\Tables\Users\Model as User;
use Systopic\System\Tables\Users\Operator as UserOperator;

$auth = $this->auth();
/** On to another page, drawing nothing here. */
$goTo = function (string $view, array $get = []) use ($auth, &$renderStyle): void {
	$renderStyle = 'none';
	\http::redirect($auth->viewHref($view) . ($get === [] ? '' : '?' . http_build_query($get)));
};

if (str_starts_with((string) $this->action, 'passkey')) {
    \Systopic\System\Auth\Passkeys::respond($this->action, !\Systopic\System\Auth\Session::active());
}

switch ($this->action) {
    case 'validateQr':
        $renderStyle = 'none';
        \client::done(['valid' => SignInCodes::known((string) \http::put('code', ''))]);
        break;
    case 'continueWithoutPasskey':
        if (\Systopic\System\Auth\Session::active()) {
            $target = \Systopic\System\Auth\Passkeys::completeSetup();
            $auth->form = 'signedIn';
            $auth->updateView('main');
            $this->enterCms(2, $target);
            break;
        }
        $goTo('login');
        break;

	// Links of older pages and other sites (linkable): the pages have addresses now.
	case 'register':
	case 'login':
	case 'resetPassword':
	case 'license':
	case 'imprint':
	case 'privacy':
	case 'releases':
		$goTo($this->action);
		break;

	case 'createAccount':
		$email = (string) \http::posted('email_create', '');
		$whitelist = str_replace('.', '\.', implode('|', defined('ACCOUNT_WHITELIST') ? ACCOUNT_WHITELIST : []));
		if ($whitelist === '' || !preg_match("~^[a-z0-9_.-]*($whitelist)$~i", $email)) {
			$this->refuse('The email address given is not whitelisted. <br>Please ask a user administrator to invite you.', 'register');
			break;
		}
		// The same answer whether or not the address has an account.
		if (\Systopic\System\Auth\Throttle::spend() && !UserLookup::byName($this->scope, $email)) {
			$user = UserOperator::register($email, UserLookup::byName($this->scope, strtolower(strstr($email, '@', TRUE) ?: $email)) !== NULL);
			if (!$this->sendActivation($user)) {
				$this->refuse('The email could not be sent. Please try again later.', 'register');
				break;
			}
			$this->scope->save($user);
		}
		\message::confirm('If this address can be registered, an activation code is on its way - please check your inbox');
		$goTo('activationCode');
		break;

	case 'sendResetCode':
		// The same answer whether or not the address has an account. Only a
		// mail that could not go out is said - the mail server's problem,
		// nothing the visitor chose.
		$user = \Systopic\System\Auth\Throttle::spend() ? UserLookup::byName($this->scope, (string) \http::posted('email_reset', '')) : NULL;
		if ($user !== NULL) {
			UserOperator::newActivationKey($user);
			if (!$this->sendResetPassword($user)) {
				$this->refuse('The email could not be sent. Please try again later.', 'resetPassword');
				break;
			}
			$this->scope->save($user);
		}
		\message::confirm('If this address is registered, a code to reset your password is on its way - please check your inbox');
		$goTo('resetCode');
		break;

	case 'activate':
	case 'reset':
		// The link of an activation or reset mail, or the code typed in: the
		// page that sets the password checks the key before it shows a field.
		$goTo('setPassword', ['key' => (string) \http::get('key', '')]);
		break;

	case 'setPassword':
		$user = $this->keyUser;
		if ($user === NULL || !UserOperator::keyValid($user)) {
			$auth->form = 'setPassword';
            $auth->updateView('main');
			break;
		}
		$problems = UserOperator::passwordProblems((string) \http::posted('password'), (string) \http::posted('password_repeat'), STAGE === 'LIVE');
		if ($problems !== []) {
			$this->refuse(implode('<br>', $problems), 'setPassword');
			break;
		}
		$this->scope->save(UserOperator::activate($user, (string) \http::posted('password')));
		$this->signIn($user, \Systopic\System\Auth\SignInLog::EMAIL_LINK);
		\message::confirm('Your new password has been set');
		$auth->form = 'signedIn';
		$this->enterCms(2);
		$auth->updateView('main');
		break;

	case 'signInMethod':
		$method = (string) \http::dataset('method');
		$auth->state->signInMethod = in_array($method, ['code', 'device_code', 'passkey', 'password', 'choose'], true) ? $method : 'choose';
		$auth->form = 'login';
		if ($auth->signInMethod() === 'device_code' && DeviceCode::current() === null) {
			DeviceCode::begin();
		}
		$auth->updateView('main');
		break;

	case 'redeemCode':
        $auth->state->signInMethod = 'code';
		$code = SignInCodes::redeem((string) (\http::posted('code') ?: \http::post('code', '')));
		$user = $code !== null ? UserLookup::byId($this->scope, (int) $code->relationId('user')) : null;
		if ($user === null) {
			$this->refuse(match (SignInCodes::$error) {
				SignInCodes::BLOCKED => 'Too many attempts. Please try again in 15 minutes.',
				SignInCodes::UNAVAILABLE => 'Codes are not set up on this server.',
				default => 'That code is wrong or has expired.',
			});
			break;
		}
		if (!$user->isActive) {
			$this->scope->save(UserOperator::joined($user));
		}
		// The code names the account. Who made it decided that, this device does not.
		$this->signIn($user, SignInLog::CODE);
        \Systopic\System\Auth\SecurityNotice::deviceSignedIn($user, $code);
		if ((string) \http::posted('passkey_supported', '') === '1' && $user->type !== User::SCREEN && \Systopic\System\Auth\Passkeys::offerSetup($user)) {
			$auth->form = 'passkeySetup';
			$auth->updateView('main');
			break;
		}
		$auth->form = 'signedIn';
		$auth->updateView('main');
        $target = null;
        if ($user->type === User::SCREEN) {
            \Systopic\System\Auth\Session::takeReturn();
            $target = \http::$root;
        }
		$this->enterCms(2, $target);
		break;

	case 'doSignIn':
		$user = \Systopic\System\Auth\Session::check((string) \http::posted('username', ''), (string) \http::posted('password', ''));
		if ($user === NULL) {
			\Systopic\System\Auth\SignInLog::write((string) \http::posted('username', ''), 'wrong username/password', \Systopic\System\Auth\SignInLog::PASSWORD);
			$this->refuse("We don't know this combination");
			break;
		}
		if (\Systopic\System\Auth\AuthConfig::mustReplace((string) \http::posted('password', ''))) {
			// Right, but too short for LIVE: no session, a new password first. By
			// mail, so guessing a short one is not enough - without an address
			// right here, or the first superuser of the setup is locked out.
			\Systopic\System\Auth\SignInLog::write((string) $user->name, 'password too short, new one required', \Systopic\System\Auth\SignInLog::PASSWORD);
			$byMail = filter_var(trim((string) $user->email), FILTER_VALIDATE_EMAIL) !== false;
			if (!$byMail && !$user->isActive) {
				$this->refuse('Your password is too short. Please ask a user administrator for a sign-in code.');
				break;
			}
			if ($byMail && !\Systopic\System\Auth\Throttle::spend()) {
				$this->refuse('Too many attempts. Please try again in 15 minutes.');
				break;
			}
			UserOperator::newActivationKey($user);
			if ($byMail && !$this->sendResetPassword($user)) {
				$this->refuse('Your password is too short and has to be replaced, but the email could not be sent. Please try again later.');
				break;
			}
			$this->scope->save($user);
			if ($byMail) {
				\message::confirm('Your password is too short and has to be replaced. A code to set a new one is on its way - please check your inbox');
				$goTo('resetCode');
			} else {
				\message::confirm('Your password is too short and has to be replaced. Please choose a new one');
				$goTo('setPassword', ['key' => (string) $user->activationKey]);
			}
			break;
		}
		$this->signIn($user, \Systopic\System\Auth\SignInLog::PASSWORD);
		if ((string) \http::posted('passkey_supported', '') === '1' && \Systopic\System\Auth\Passkeys::offerSetup($user)) {
			$auth->form = 'passkeySetup';
			$auth->updateView('main');
		} else {
			$auth->form = 'signedIn';
			$auth->updateView('main');
			$this->enterCms(2);
		}
		break;

	case 'logout':
		$goTo('loggedOut');
		break;
}
