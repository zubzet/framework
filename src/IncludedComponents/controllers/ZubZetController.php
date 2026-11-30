<?php

    use ZubZet\Framework\Authentication\APIKey;
    use ZubZet\Framework\Authentication\PasswordHash\Password;
    use ZubZet\Framework\Authentication\Permission\User;
    use ZubZet\Framework\Authentication\Session;
    use ZubZet\Framework\Logger\LogEventType;
    use ZubZet\Framework\Logger\Logger;

    class ZubZetController {

        public function health(Request $req, Response $res) {
            // The buffer discards connection warnings PHP 8.0 emits instead of throwing
            ob_start();
            try {
                db()->exec("SELECT 1");
                $healthy = true;
            } catch(\Throwable) {
                $healthy = false;
            }
            ob_end_clean();

            if(!$healthy) http_response_code(503);
            return $res->json(["status" => $healthy ? "healthy" : "unhealthy"]);
        }

        public function changePassword(Request $req, Response $res) {
            $account = user()->isLoggedIn ? User::byId(user()->userId) : null;
            if(is_null($account)) return $res->error("Not logged in");

            $formResult = $req->validateForm([
                (new FormField("password_current"))->required(),
                (new FormField("password_new"))->required()->length(Password::MIN_LENGTH_BYTES, Password::MAX_LENGTH_BYTES),
                (new FormField("password_repeat"))->required(),
            ]);

            if($formResult->hasErrors) return $res->formErrors($formResult->errors);

            $currentPassword = $req->getPost("password_current");
            $newPassword = $req->getPost("password_new");

            // An array passes the length rule by its item count and would only
            // fail once it reaches the hashing, so it is turned away here
            if(!is_string($currentPassword) || !is_string($newPassword)) {
                return $res->error("Invalid input");
            }

            if($newPassword !== $req->getPost("password_repeat")) {
                $formResult->addCustomError("password_repeat", "password_mismatch");
                return $res->formErrors($formResult->errors);
            }

            // Wrong current passwords count against the same limit as wrong logins
            if(!$account->checkLoginTries()) {
                $formResult->addCustomError("password_current", "too_many_login_tries");
                return $res->formErrors($formResult->errors);
            }

            if(!$account->verifyPassword($currentPassword)) {
                $account->recordLoginTry();
                $formResult->addCustomError("password_current", "password_wrong");
                return $res->formErrors($formResult->errors);
            }

            $account->updatePassword($newPassword);

            logger(Logger::ZUBZET)->info(LogEventType::PASSWORD_RESET, [
                "userId" => $account->id(),
                "reason" => "change",
            ]);

            return $res->success();
        }

        public function clearSessions(Request $req, Response $res) {
            $account = user()->isLoggedIn ? User::byId(user()->userId) : null;
            if(is_null($account)) return $res->error("Not logged in");

            // A key or session that has not passed a check cannot end the owner's logins
            $req->requireFreshTwoFactor();

            Session::clearForUser($account);

            return $res->success();
        }

        public function renameToken(Request $req, Response $res) {
            $uuid = $req->getPost("uuid", "");
            if(!is_string($uuid)) return $res->error("Unknown token");

            // The kind picks the lookup, and each one only finds its own rows, so
            // a session cannot be addressed as an api key either. A type the form
            // never offers compares equal to nothing and lands on default
            $token = match($req->getPost("type", "")) {
                "session" => Session::byUuid($uuid),
                "api-key" => APIKey::byUuid($uuid),
                default => null,
            };

            // An unknown uuid and somebody else's are both not owned, so neither can be probed
            if(!user()->isLoggedIn || is_null($token) || $token->userId() !== user()->userId) return $res->error("Unknown token");

            // The name is client input and the column takes 255 characters
            $name = $req->getPost("name", "");
            if(!is_string($name)) return $res->error("Invalid input");
            $name = mb_substr(trim($name), 0, 255);

            $token->setName(empty($name) ? null : $name);

            return $res->success();
        }

        public function revokeToken(Request $req, Response $res) {
            $uuid = $req->getPost("uuid", "");
            if(!is_string($uuid)) return $res->error("Unknown token");

            $token = match($req->getPost("type", "")) {
                "session" => Session::byUuid($uuid),
                "api-key" => APIKey::byUuid($uuid),
                default => null,
            };

            if(!user()->isLoggedIn || is_null($token) || $token->userId() !== user()->userId) return $res->error("Unknown token");

            // Revoking a key or login is as final as clearing them
            $req->requireFreshTwoFactor();

            $token->invalidate();

            return $res->success();
        }

        public function createApiKey(Request $req, Response $res) {
            $account = user()->isLoggedIn ? User::byId(user()->userId) : null;
            if(is_null($account)) return $res->error("Not logged in");

            // A new key outlives the session that asks for it, so a stale one may not mint it
            $req->requireFreshTwoFactor();

            // A key minting keys would turn one leaked short-lived key into a permanent one
            if(Session::byToken(user()->getSessionToken()) instanceof APIKey) return $res->error("An api key cannot create api keys");

            // A key records no exec user, so one minted while logged in as someone else would hide who made it
            if(user()->execUserId !== user()->userId) return $res->error("A login as another user cannot create api keys");

            // The name is client input and the column takes 255 characters
            $name = $req->getPost("name", "");
            $name = is_string($name) ? mb_substr(trim($name), 0, 255) : "";

            $key = APIKey::add($account, name: empty($name) ? null : $name);

            $lifetime = $req->getPost("lifetime");
            if($lifetime === "never") {
                $key->setCanExpire(false);
            } else {
                // Only offered lifetimes are accepted, so no client input reaches DateTime
                $days = array_key_exists((int) $lifetime, APIKey::LIFETIMES)
                    ? (int) $lifetime
                    : array_key_first(APIKey::LIFETIMES);

                // Anchored to the database-written created, since PHP may run on another timezone
                $key->setExpiresAt(new DateTime("{$key->created()} +{$days} days"));
            }

            // The single moment the token is readable to its owner
            return $res->success(["token" => $key->token()]);
        }


        public function startTwoFactor(Request $req, Response $res) {
            $account = user()->isLoggedIn ? User::byId(user()->userId) : null;
            if(is_null($account)) return $res->error("Not logged in");

            // An active two factor is replaced by disabling it first, so a stolen
            // session cannot quietly swap the secret for one it holds itself
            if($account->hasTwoFactor()) return $res->error("Two factor is already active");

            // A hijacked session may not enrol its own authenticator; an account without a password has nothing to ask
            if(!empty($account->getField("password"))) {
                $password = $req->getPost("password_current", "");
                if(!is_string($password)) return $res->error("Invalid input");

                // Wrong current passwords count against the same limit as wrong logins
                if(!$account->checkLoginTries()) return $res->error("Too many login tries. Try again later.");

                if(!$account->verifyPassword($password)) {
                    $account->recordLoginTry();
                    return $res->error("Wrong password");
                }
            }

            $totp = $account->startTwoFactor();

            // The single moment the secret is readable to its owner
            return $res->success([
                "secret" => $totp->getSecret(),
                "uri" => $totp->getProvisioningUri(),
            ]);
        }

        public function confirmTwoFactor(Request $req, Response $res) {
            $account = user()->isLoggedIn ? User::byId(user()->userId) : null;
            if(is_null($account)) return $res->error("Not logged in");

            // Without this the guard inside confirmTwoFactor would answer an
            // already active account with "Wrong code", which reads as a typo
            if($account->hasTwoFactor()) return $res->error("Two factor is already active");

            $code = $req->getPost("code", "");
            if(!is_string($code)) return $res->error("Invalid input");

            if(!$account->confirmTwoFactor(trim($code))) return $res->error("Wrong code");

            // Turning it on is a passed check, and it forgives what the session spent on typos
            $session = Session::byToken(user()->getSessionToken());
            if(!is_null($session)) {
                $session->recordTwoFactor();
                $session->resetTwoFactorTries();
            }

            logger(Logger::ZUBZET)->info(LogEventType::ACCOUNT_UPDATED, [
                "userId" => $account->id(),
                "reason" => "two-factor-enabled",
            ]);

            return $res->success();
        }

        public function disableTwoFactor(Request $req, Response $res) {
            $account = user()->isLoggedIn ? User::byId(user()->userId) : null;
            if(is_null($account)) return $res->error("Not logged in");

            if(!$account->hasTwoFactor()) return $res->error("Two factor is not active");

            // A current code rather than the password: accounts here may carry no
            // password at all, and whoever cannot produce a code is locked out anyway
            $code = $req->getPost("code", "");
            if(!is_string($code)) return $res->error("Invalid input");

            if(!$account->verifyTwoFactorCode(trim($code))) {
                if($this->spendTwoFactorTry($res)) return $res->error("Too many wrong codes. Signed out.");
                return $res->error("Wrong code");
            }

            $account->disableTwoFactor();

            logger(Logger::ZUBZET)->info(LogEventType::ACCOUNT_UPDATED, [
                "userId" => $account->id(),
                "reason" => "two-factor-disabled",
            ]);

            return $res->success();
        }


        // A wrong code costs the session a try. Once the last one is gone the
        // session is invalidated and the cookie removed - the visitor is out.
        private function spendTwoFactorTry(Response $res): bool {
            $session = Session::byToken(user()->getSessionToken());
            if(is_null($session)) return false;

            if(0 < $session->spendTwoFactorTry()) return false;

            $session->invalidate();
            $res->unsetCookie("z_login_token", domainScope: $res->getCookieDomainScope());

            return true;
        }

        // Redeems the login's challenge here, so an overridden LoginController cannot skip it
        public function twoFactorLogin(Request $req, Response $res) {
            $challenge = $req->getPost("challenge");
            if(empty($challenge) || !is_string($challenge)) return $res->error("Missing challenge");

            $challengeObj = model("z_login")->getTwoFactorChallenge($challenge);
            if(is_null($challengeObj)) return $res->error("Invalid challenge");

            $code = $req->getPost("code");
            if(empty($code) || !is_string($code)) return $res->error("Missing code");

            $user = User::byId($challengeObj["userId"]);
            if(is_null($user)) return $res->error("Invalid challenge");

            // Wrong codes count the same as wrong passwords
            if(!$user->checkLoginTries()) {
                return $res->error("Too many login tries. Try again later.");
            }

            if(!$user->verifyTwoFactorCode(trim($code))) {
                model("z_login")->newLoginTry($user->id());
                return $res->error("Invalid code");
            }

            model("z_login")->invalidateTwoFactorChallenge($challengeObj["id"]);

            $res->loginAs($user->id(), recordTwoFactor: true);

            return $res->success();
        }

        /**
         * Asks a login that already exists for a fresh code and stamps the moment
         * on the session it arrived with. No challenge is involved - the password
         * step happened whenever this session was created.
         */
        public function refreshTwoFactor(Request $req, Response $res) {
            $account = user()->isLoggedIn ? User::byId(user()->userId) : null;
            if(is_null($account)) return $res->error("Not logged in");

            if(!$account->hasTwoFactor()) return $res->error("Two factor is not active");

            $code = $req->getPost("code", "");
            if(!is_string($code)) return $res->error("Invalid input");

            if(!$account->verifyTwoFactorCode(trim($code))) {
                if($this->spendTwoFactorTry($res)) return $res->error("Too many wrong codes. Signed out.");
                return $res->error("Wrong code");
            }

            // The token that authenticated this request is the one being stamped
            $session = Session::byToken(user()->getSessionToken());
            if(is_null($session)) return $res->error("Not logged in");

            $session->recordTwoFactor();
            // A passed check forgives what the session spent on typos
            $session->resetTwoFactorTries();

            return $res->success();
        }

    }

?>
