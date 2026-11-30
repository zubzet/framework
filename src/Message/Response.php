<?php

    namespace ZubZet\Framework\Message;

    use PHPMailer\PHPMailer\PHPMailer;

    use ZubZet\Framework\Form\Upload;
    use ZubZet\Framework\Support\Rest;
    use ZubZet\Framework\Logger\Logger;
    use ZubZet\Framework\Logger\LogEventType;
    use ZubZet\Framework\Message\Output\State;
    use ZubZet\Framework\Form\Validation\Result;
    use ZubZet\Framework\Authentication\Session;
    use ZubZet\Framework\Rendering\CanRenderView;
    use ZubZet\Framework\Rendering\Resolver\DefaultLayout;

    /**
     * @var object $opt Holds options needed for rendering
     */
    $opt = [];

    /**
     * The Response class provides functions used by controllers to respond to requests
     */
    class Response extends RequestResponseHandler {

        use CanRenderView;
        use DefaultLayout;

        public State $output;

        public function __construct() {
            $this->output = new State;
            parent::__construct();
        }

        /**
         * Reroutes to another action by re-dispatching internally, without an HTTP redirect
         * @param string[] $path Path to where to reroute to
         * @param bool $alias True if $path is overlaid onto the current URL parts (index by index) before dispatching
         * @param bool $final Executes and exits if set to true
         */
        public function reroute($path = [], $alias = false, $final = false) {
            if(!$alias) {
                zubzet()->reroute($path);
            } else {
                $parts = array_values(request()->getUrlParts());
                foreach($path as $i => $pathPart) {
                    $parts[$i] = $pathPart;
                }
                zubzet()->reroute($parts);
            }
            if($final) throw new EndOfRequest;
        }

        /**
         * Reroutes at the user's client by sending a Location header and exiting
         * @param string $url The URL to reroute to, appended directly to $root
         * @param string $root The root URL, defaults to the app's rootFolder
         */
        public function rerouteUrl($url = "", $root = null) {
            if ($root === null) $root = $this->booter->rootFolder;
            header("location: ".$root.$url);
            throw new EndOfRequest;
        }

        /**
         * Sets a cookie just like the standard PHP function. (Pass-through)
         * The arguments are read via func_get_args() and forwarded unchanged; the result of setcookie() is discarded.
         * See: https://www.php.net/manual/en/function.setcookie.php
         */
        public function setCookie() {
            setcookie(...func_get_args());
        }

        /**
         * Whether the framework's own cookies carry the `Secure` attribute:
         * derived from the configured `host`, so an HTTPS deployment needs no
         * setting and a plain-HTTP one is not locked out.
         */
        public function cookieSecure(): bool {
            // A scheme is case insensitive
            return 0 === stripos((string) config("host"), "https://");
        }

        // One attribute set for the framework's own cookies, scoped like the login cookie
        public function setFrameworkCookie(string $name, string $value, int $lifetime): void {
            // Not HttpOnly: the session watcher in the body component reads the login cookie
            $this->setCookie($name, $value, [
                "expires" => time() + $lifetime,
                "path" => "/",
                "domain" => $this->getCookieDomainScope(),
                "secure" => $this->cookieSecure(),
                "httponly" => false,
                "samesite" => "Lax",
            ]);
        }

        /**
         * Removes a cookie at the client and from the current request's input
         * @param string $name Name of the cookie
         * @param string $path Path on the server, must match the one used when setting the cookie
         * @param string $domainScope The domain scope of the cookie, must match the one used when setting the cookie
         */
        public function unsetCookie(string $name, string $path = "/", string $domainScope = "") {
            unset(request()->input->COOKIE[$name]);
            setcookie(
                $name,
                '',
                1, // 1970-01-01 00:00:01
                $path,
                $domainScope,
            );
        }

        /**
         * Creates an upload object that handles the rest of the upload.
         * @return Upload A new instance of the Upload class
         */
        public function upload(): Upload {
            return new Upload;
        }

        /**
         * Gets a new Rest object
         * @param array $payload Data payload
         */
        private function getNewRest(array $payload): Rest {
            return new Rest(
                $payload,
                request()->getUrlParts(),
            );
        }

        /**
         * Echoes the payload as pretty-printed JSON with an added `meta` block. The Content-Type is `application/json` for a client that asks for JSON and `text/plain` for any other, see restContentType()
         * @param array $payload Data payload
         * @param bool $die Whether to exit after echoing, true by default
         */
        public function generateRest(array $payload, bool $die = true): void {
            $this->getNewRest($payload)->execute($die, fn() => $this->sendRestContentType());
        }

        /**
         * The Content-Type of a REST reply. PHP's default text/html would let
         * markup inside a value run in a browser that opens the endpoint, so
         * it is never that.
         *
         * A client that names application/json in its Accept header gets it.
         * Any other client gets text/plain: jQuery parses a reply sent as
         * application/json itself, and code that calls JSON.parse() on the
         * answer of a plain $.post() would then be handed an object.
         */
        private function restContentType(): string {
            $accept = strtolower((string) (request()->input->SERVER["HTTP_ACCEPT"] ?? ""));
            if(str_contains($accept, "application/json")) return "application/json";

            return "text/plain; charset=utf-8";
        }

        private function sendRestContentType(): void {
            // Output that has already started cannot get a header anymore
            if(headers_sent()) return;

            // An application that has set a Content-Type itself keeps it
            foreach(headers_list() as $header) {
                if(0 === stripos($header, "Content-Type:")) return;
            }

            header("Content-Type: " . $this->restContentType());
            // The reply differs by the Accept header, and a browser must not guess another type from the content
            header("Vary: Accept", false);
            header("X-Content-Type-Options: nosniff");
        }

        /**
         * Sends a JSON response.
         *
         * Sets `Content-Type: application/json` and emits `$data` JSON-encoded without exiting (unlike generateRest()), so any later output is appended to the JSON.
         *
         * @param mixed $data The value to encode as JSON.
         * @param int $encodingOptions Bitmask of json_encode() options (e.g. JSON_PRETTY_PRINT).
         * @throws \JsonException If encoding fails. Note that JSON_THROW_ON_ERROR is automatically added to $encodingOptions.
         */
        public function json(mixed $data, int $encodingOptions = 0): void {
            header('Content-Type: application/json');
            header("X-Content-Type-Options: nosniff");
            echo json_encode($data, $encodingOptions | JSON_THROW_ON_ERROR);
        }

        /**
         * Generates a Rest error object: logs a REST_ERROR warning, echoes `{"error":{"code","message"}}` as pretty-printed JSON with the Content-Type of generateRest() (no HTTP status is sent) and exits
         * @param string $code Code
         * @param string $message Error message
         */
        public function generateRestError($code, $message) {
            logger(Logger::ZUBZET)->warning(LogEventType::REST_ERROR, [
                "code" => $code,
                "message" => $message
            ]);

            $this->sendRestContentType();
            $this->getNewRest([$code => $message])->ShowError($code, $message);
        }

        /**
         * Sends an email to an address
         * @param string $to Mail address
         * @param string $subject Subject of the mail
         * @param string $document View
         * @param string $lang Language identifier ("EN", "DE_Formal"...)
         * @param array $options Options to use in the view
         * @param string $layout Layout name: ".php" is stripped, "_layout" is appended, and "layout/" is prefixed unless that path exists in the app views ("mail" -> layout/mail_layout). The default "email" needs an app layout/email_layout; the framework only ships mail_layout
         * @param string[] $attachments Contents of each attachment, not their path. Array keys can be used to set the filename i.e. $filename => $content
         * @param ?string $senderName Display name of the sender, defaults to the pageName
         */
        public function sendEmail($to, $subject, $document, $lang = "en", $options = [], $layout = "email", array $attachments = [], ?string $senderName = null) {
            //Import the email template
            $layout = str_replace(".php", "", $layout);
            $layout = str_replace("_layout", "", $layout);
            $layout = "$layout"."_layout";

            // Since 1.3.0 views are .blade.php; probe that so a path-style layout
            // (e.g. "rendering/mail_layout") is not mistaken for a bare name and
            // wrongly prefixed with "layout/".
            if(!file_exists($this->getZViews()."$layout.blade.php")) {
                if(substr($layout, 0, 7) !== "layout/") {
                    $layout = "layout/$layout";
                }
            }

            //Overwrite the language
            $lang = strtolower($lang ?? "en");
            $options["overwrite_lang"] = $lang;

            if(is_array($subject)) {
                foreach ($subject as $key => $val) {
                    $subject[strtolower($key)] = $val;
                }
                if(isset($subject[$lang])) {
                    $subject = $subject[$lang];
                } else {
                    $subject = $subject["en"];
                }
            }
            $subject = "=?utf-8?b?".base64_encode($subject)."?=";
            
            $options["application_root"] = $this->getBooterSettings("host") . $this->booter->rootFolder;

            //Render the email template
            ob_start();
            $this->echoView($document, $options, $layout);
            $content = ob_get_clean();
            if (ob_get_contents()) ob_end_clean();

            $from = $this->getBooterSettings("mail_from") ?? $this->getBooterSettings("mail_user");
            if(!filter_var($from, FILTER_VALIDATE_EMAIL)) {
                throw new \Exception("mail_user '$from' is not a valid mail. Try using mail_from instead.");
            }

            try {
                $mail = new PHPMailer(true);

                //Server settings
                $mail->SMTPDebug = 0;
                $mail->isSMTP();                                            // Set mailer to use SMTP
                $mail->Host       = $this->getBooterSettings("mail_smtp");  // Specify main and backup SMTP servers
                $mail->SMTPAuth   = true;
                $mail->Username   = $this->getBooterSettings("mail_user");  
                $mail->Password   = $this->getBooterSettings("mail_password");
                $mail->SMTPSecure = $this->getBooterSettings("mail_security", default: "tls");
                $mail->Port       = $this->getBooterSettings("mail_port");  // TCP port to connect to

                //Recipients
                $mail->setFrom($from, $senderName ?? config("pageName"));
                $mail->addAddress($to);

                // Content
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body    = $content;
                $mail->AltBody = strip_tags(str_replace("<br>", "\n\r", $content));
                $mail->CharSet = 'UTF-8';

                // Attachments
                foreach($attachments as $filename => $attachment) {
                    $mail->addStringAttachment($attachment, $filename);
                }

                $mail->send();
            } catch (\Exception $e) {
                echo "Message could not be sent. Mailer Error: {$mail->ErrorInfo}";
                return false;
            }

            return true;
        }

        /**
         * Sends an email to a user
         * @param int $userId ID of the target user
         * @param string|array $subject Subject of the mail, or an array keyed by language code
         * @param string $document View of the mail
         * @param array $options Options for use in the view
         * @param string $layout Layout to use
         * @return bool True if the mail was sent, false if sending failed
         * @throws \Exception If the user is not found or has no email address
         */
        public function sendEmailToUser($userId, $subject, $document, $options = [], $layout = "mail") {
            $target = model("z_user")->getUserById($userId);

            if(is_null($target)) {
                throw new \Exception("User with ID $userId not found.");
            }

            if(is_null($target["email"])) {
                throw new \Exception("User with ID $userId has no email address.");
            }

            $langObj = model("z_general")->getLanguageById($target["languageId"]);
            $language = isset($langObj["value"]) ? $langObj["value"] : $this->getBooterSettings("anonymous_language");
            return $this->sendEmail($target["email"], $subject, $document, $language, $options, $layout);
        }

        /**
         * Logs the current user in as someone else, sets the z_login_token cookie and logs the event, without any permission check
         * @param int $userId ID of the user to sudo into
         * @param ?int $user_exec ID of the executing user, null makes it a normal login as $userId
         * @param ?string $name An optional name for the session
         * @param ?string $reason Why the session was created, e.g. why an admin impersonates
         */
        public function loginAs(int $userId, ?int $user_exec = null, ?string $name = null, ?string $reason = null, bool $recordTwoFactor = false) {
            if($user_exec === null) $user_exec = $userId;

            $session = model("z_login", $this->booter->z_framework_root)
                ->createLoginToken($userId, $user_exec, $name, $reason, recordTwoFactor: $recordTwoFactor);

            $this->setFrameworkCookie(
                "z_login_token",
                $session->token(),
                (int) config("loginTimeoutSeconds", default: TIMESPAN_DAY_7),
            );
            $this->deleteOldLoginCookieDomainScope();

            if ($userId == $user_exec) {
                logger(Logger::ZUBZET)->info(LogEventType::USER_LOGGED_IN, ["userId" => $userId]);
            } else {
                logger(Logger::ZUBZET)->info(LogEventType::USER_LOGGED_IN_ANOTHER, [
                    "userId" => $userId,
                    "userId_exec" => $user_exec
                ]);
            }
        }

        public function getCookieDomainScope(): string {
            $cookieScope = "";
            if(configSwitch("login_scope_allow_subdomains", false)) {
                $cookieScope = "." . $this->booter->req->getDomain();
            }
            return $cookieScope;
        }

        /**
         * Generates a generic error: sends `{"result":"error","message":...}` plus the payload as JSON via generateRest() and exits the script
         * @param string $message An error message
         * @param mixed[] $payload An optional payload that will be added to the result
         */
        public function error($message = "", $payload = []) {
            $result = ["result" => "error", "message" => $message];
            $result = array_merge($result, $payload);
            $this->generateRest($result);
        }

        /**
         * Sends an error array generated by validateForm() from Request. Exit
         * @param array[] $errors The error array, a list of ["name" => ..., "type" => ...] entries. Further error arrays can be passed as extra arguments and are merged; non-array arguments are ignored.
         */
        public function formErrors($errors) {
            $errors = array_filter(func_get_args(), function($var) { return is_array($var); });
            $this->generateRest(["result" => "formErrors", "formErrors" => array_merge(...$errors)]);
        }

        /**
         * Sends a success message to the client. Exit
         * @param mixed[] $payload An optional payload that will be added to the result
         */
        public function success($payload = []) {
            $result = ["result" => "success"];
            $result = array_merge($result, $payload);
            $this->generateRest($result);
        }

        /**
         * Logs the user out: invalidates the DB session and deletes the login cookie (when sudoed, logs in as the exec user instead), then redirects to the root and exits
         */
        public function logout() {
            $user = $this->booter->user;
            if(!$user->isLoggedIn) {
                return $this->rerouteUrl();
            }

            // Deactivate the session in the db
            if(!is_null($user->getSessionToken())) {
                model("z_login")->invalidateSession(
                    Session::byToken($user->getSessionToken()),
                );
            }

            $this->deleteOldLoginCookieDomainScope();

            logger(Logger::ZUBZET)->info(LogEventType::USER_LOGGED_OUT, ["userId" => $user->userId]);

            // Replace the login cookie: when sudoed, with the exec user's
            // new session; otherwise delete it so the client is fully out.
            if($user->userId != $user->execUserId) {
                $this->loginAs($user->execUserId);
            } else {
                $this->unsetCookie(
                    "z_login_token",
                    domainScope: $this->getCookieDomainScope(),
                );
            }

            return $this->rerouteUrl();
        }

        /**
         * Deletes the login token for the domain specified in 
         * `login_scope_allow_subdomains_delete_domainscope_name`.
         * Helpful when `login_scope_allow_subdomains` is altered after users already logged in.
         */
        private function deleteOldLoginCookieDomainScope(): void {
            $deleteOldCookieDomainScope = $this->getBooterSettings("login_scope_allow_subdomains_delete_domainscope_name");
            if (!is_null($deleteOldCookieDomainScope)) {
                $this->unsetCookie(
                    "z_login_token",
                    domainScope: $deleteOldCookieDomainScope,
                );
            }
        }

        /**
         * Inserts a set into the database with data from a form. Updates if the set already exists
         * @param string $table Table name in the database
         * @param string $pkField Name of the primary key field in the database
         * @param string $pkType Type of the primary key field ("s"/"i"...)
         * @param string|int $pkValue Value of the primary key in the row to change
         * @param Result $validationResult Result of the validation
         * @param array $fixed Fixed values to add, which are not coming from the form
         * @return string|int The given $pkValue after an update, the new insert id after an insert
         */
        public function insertOrUpdateDatabase(string $table, string $pkField, string $pkType, $pkValue, Result $validationResult, array $fixed = []) {
            $db = $this->booter->z_db;
            $sql = "SELECT `$pkField` FROM `$table` WHERE `$pkField`=?";
            $db->exec($sql, $pkType, $pkValue);
            if($db->countResults() > 0) {
                $this->updateDatabase($table, $pkField, $pkType, $pkValue, $validationResult, $fixed);
                return $pkValue;
            }
            return $this->insertDatabase($table, $validationResult, $fixed);
        }

        /**
         * Updates a database row with data from a user-filled form
         * @param string $table Table name in the database
         * @param string $pkField Name of the primary key field in the database
         * @param string $pkType Type of the primary key field ("s"/"i"...)
         * @param string $pkValue Value of the primary key in the row to change
         * @param Result $validationResult Result of the validation
         * @param array $fixed Extra column => value pairs to write, bound as strings. File fields are uploaded first and array values are stored as JSON.
         */
        public function updateDatabase(string $table, string $pkField, string $pkType, $pkValue, Result $validationResult, array $fixed = []) {
            //First check for file uploads
            $this->uploadFromForm($validationResult);

            $fields = [];
            $values = [];
            $types = "";

            // Gather all fields from the form
            foreach($validationResult->fields as $field) {
                if($field->noSave) continue;
                if($field->dbField == $pkField && $field->value == $pkValue) continue;

                $fields[] = $field->dbField;
                // Array values (e.g. from multi-select) are stored as JSON;
                // mysqli bind_param can't bind a PHP array directly.
                $values[] = is_array($field->value) ? json_encode($field->value) : $field->value;
                $types .= $field->dataType;
            }

            // Gather fixed values
            foreach($fixed as $field => $value) {
                if($field == $pkField && $value == $pkValue) continue;

                $fields[] = $field;
                $values[] = $value;
                $types .= "s";
            }

            // Build the query
            $sql = "UPDATE `$table` SET";
            $sql .= " `".implode("`=?,`", $fields)."`=? ";

            // Filtering condition
            $sql .= "WHERE `$pkField` = ?;";
            $values[] = $pkValue;

            $this->booter->z_db->exec($sql, $types.$pkType, ...$values);
        }

        /**
         * Inserts a set into the database with data from a form. File fields are uploaded first and array values are stored as JSON.
         * @param string $table Table name in the database
         * @param Result $validationResult Result of the validation
         * @param array $fixed Some values to add to the database that were not in the FormResult
         * @return int|string|null Id of the inserted set
         */
        public function insertDatabase(string $table, Result $validationResult, array $fixed = []) {
            $this->uploadFromForm($validationResult);

            //then do other stuff for normal database activity
            $db = $this->booter->z_db;
            $vals = [];

            $sqlParams = [];
            $sqlValues = [];

            $types = "";

            foreach ($fixed as $col => $val) {
                $sqlParams[] = "`$col`";
                $types .= "s";
                $sqlValues[] = "?";
                $vals[] = $val;
            }

            for ($i = 0; $i < count($validationResult->fields); $i++) {
                $field = $validationResult->fields[$i];
                if ($field->noSave) continue;
                $sqlParams[] = ("`" . $field->dbField . "`");
                $sqlValues[] = "?";
                $types .= $field->dataType;
                // Array values (e.g. from multi-select) are stored as JSON;
                // mysqli bind_param can't bind a PHP array directly.
                $vals[] = is_array($field->value) ? json_encode($field->value) : $field->value;
            }

            $sqlCmdParams = implode(",", $sqlParams);
            $sqlCmdValues = implode(",", $sqlValues);

            $sql = "INSERT INTO `$table` ($sqlCmdParams) VALUES ($sqlCmdValues)";
            $db->exec($sql, $types, ...$vals);
            
            return $db->getInsertId();
        }

        private function uploadFromForm(Result $validationResult) {
            foreach ($validationResult->fields as $field) {
                if ($field->isFile) {
                    $upload = $this->upload();

                    if(empty(request()->getFile($field->name))) {
                        $field->noSave = true;
                        continue;
                    }

                    //TODO: Might take required into account
                    $uploadCode = $upload->upload(
                        request()->getFile($field->name),
                        $this->booter->req->getBooterSettings("uploadFolder", default: "uploads/"),
                        $field->rules["fileMaxSize"] ?? 0,
                        $field->rules["types"] ?? [],
                    );
                    if ($uploadCode) $this->error("Upload error: " . $uploadCode);
                    $field->value = $upload->fileId;
                }
            }
        }

        /**
         * Executes a "Create Edit Delete". Per posted row (Z): create inserts, edit updates WHERE id = dbId, delete only sets active = 0; the table needs id and active columns and table/column names are not escaped.
         * @param string $table The name of the affected table in the database
         * @param Result $validationResult The result of a validated CED
         * @param array $fix Fixed values. For example, fix user ID not set by the client
         */
        public function doCED($table, $validationResult, $fix = []) {
            if ($validationResult->doNothing) return;

            $db = $this->booter->z_db;
            $name = $validationResult->name;

            foreach (request()->getPost($name) as $item) {
                $z = $item["Z"];

                if ($z == "create") {
                    $types = "";
                    $fields = [];
                    $values = [];
                    $sqlValues = [];
                    foreach ($validationResult->fields as $field) {
                        $types .= $field->dataType;
                        $fields[] = $field->name;
                        $sqlValues[] = "?";
                        $values[] = $item[$field->name];
                    }
                    foreach ($fix as $k => $f) {
                        $sqlValues[] = "?";
                        $values[] = $f;
                        $fields[] = $k;
                        $types.="s";
                    }

                    $fields = implode(",", $fields);
                    $sqlValues = implode(",", $sqlValues);

                    $sql = "INSERT INTO $table ($fields) VALUES ($sqlValues)";
                    $db->exec($sql, $types, ...$values);
                } else if ($z == "edit") {
                    $types = "";
                    $values = [];
                    $dbId = $item["dbId"];
                    if (!isset($dbId)) {
                        $this->error();
                    }

                    $sql = "UPDATE $table SET";
                    for ($i = 0; $i < count($validationResult->fields); $i++) {
                        $field = $validationResult->fields[$i];

                        $types .= $field->dataType;
                        $values[] = $item[$field->name];
                        $sql .= " " . $field->name . " = ?";

                        if ($i < (count($validationResult->fields) - 1)) {
                            $sql .= ",";
                        }
                    }

                    $types .= "i";
                    $values[] = $dbId;
                    $sql .= " WHERE id = ?";
                    $db->exec($sql, $types, ...$values);
                } else if ($z == "delete") {
                    $sql = "UPDATE $table SET active = 0 WHERE id = ?";
                    $db->exec($sql, "i", $item["dbId"]);
                } else {
                    $this->error();
                }
            }

        }
    }

?>
