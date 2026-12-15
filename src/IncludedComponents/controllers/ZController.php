<?php

    use ZubZet\Framework\Authentication\Organization;
    use ZubZet\Framework\Authentication\Permission\BuiltInPermission;
    use ZubZet\Framework\Authentication\Permission\User;
    use ZubZet\Framework\Logger\LogEventType;
    use ZubZet\Framework\Logger\Logger;
    use ZubZet\Framework\Maintenance\MaintenanceHandler;
    use ZubZet\Framework\Message\Response;

    /**
     * The ZController contains actions for the admin dashboard / panel
     */
    class ZController extends z_controller {

        public function __construct(Request $req, Response $res) {
            $res->setDefaultLayout("layout/z_admin_layout.php");
        }

        // Dashboard: one card per admin section the requesting user can access.
        public function action_index(Request $req, Response $res) {
            $req->checkPermission(BuiltInPermission::ADMIN_PANEL);
            return $res->render("administration/dashboard.php");
        }

        public function action_maintenance(Request $req, Response $res) {
            $req->checkPermission(BuiltInPermission::ADMIN_MAINTENANCE);

            if($req->isAction("bypass-maintenance")) {
                $res->setCookie(MaintenanceHandler::$COOKIE_KEY, "true", [
                    "expires" => time() + TIMESPAN_DAY_1,
                    // Without the trailing slash, so the bare root sends it too
                    "path" => rtrim($req->getRootFolder(), "/") ?: "/",
                    "secure" => $res->cookieSecure(),
                    "samesite" => "Lax",
                ]);
                return $res->success();
            }

            return $res->render("administration/maintenance.php", [
                "isActive" => MaintenanceHandler::isActive(),
                "mode" => MaintenanceHandler::getMode(),
                "browserCanBypass" => MaintenanceHandler::checkBypassCookie(),
            ]);
        }

        // Action for adding a user
        public function action_add_user(Request $req, Response $res) {
            $req->checkPermission(BuiltInPermission::ADMIN_USER_ADD);

            if(!$req->hasFormData()) {
                return $res->render("administration/add_user.php", [
                    "organizations" => $this->makeFood($this->getOrganizations($req), "id", "name"),
                ]);
            }

            $formResult = $req->validateForm([
                (new FormField("email"))->unique("z_user", "email"),
                (new FormField("organization"))->in(array_column($this->getOrganizations($req), "id")),
            ]);

            if(is_array($req->getPost("organization"))) $formResult->addCustomError("organization", "in");

            $email = $req->getPost("email");
            if(!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $formResult->addCustomError("email", "filter");
            }

            if($formResult->hasErrors) {
                return $res->formErrors($formResult->errors);
            }

            try {
                $userId = $req->getModel("z_user", $res->getZRoot())->add(
                    empty($email) ? null : $email,
                    $req->getPost("password"),
                    date("Y-m-d H:i:s"),
                );
            } catch(\Exception $e) {
                $formResult->addCustomError("password", "filter");
                return $res->formErrors($formResult->errors);
            }

            $this->applyOrganization($userId, $req->getPost("organization"));

            return $res->success();
        }

        // Action for editing a user
        public function action_edit_user(Request $req, Response $res) {
            $req->checkPermission(BuiltInPermission::ADMIN_USER_LIST);

            $userId = $req->getParameters(0, 1);
            if(empty($userId) && $userId !== '0') {
                return $res->render("administration/user_select.php", [
                    "users" => $req->getModel("z_user")->getUserList(),
                ]);
            }

            $req->checkPermission(BuiltInPermission::ADMIN_USER_EDIT);

            // Turns two factor off, the way back in for an owner who lost their authenticator
            if($req->isAction("disable_two_factor")) {
                $account = User::byId($userId);
                if(is_null($account)) return $res->error("Unknown user");

                if(!$account->hasTwoFactor()) return $res->error("Two factor is not active");

                // Taking another account's second factor away needs a recent check of the admin's own
                $req->requireFreshTwoFactor();

                $account->disableTwoFactor();

                logger(Logger::ZUBZET)->info(LogEventType::ACCOUNT_UPDATED, [
                    "userId" => $account->id(),
                    "reason" => "two-factor-force-disabled",
                ]);

                return $res->success();
            }

            $user = $req->getModel("z_user")->getUserById($userId);
            if(empty($user)) return zubzet()->executePath(["error", "404"]);

            $email = $user["email"];

            // Plain roles and the groups the user already holds, offered and accepted alike
            $roles = $req->getModel("z_general")->getTableWhere("z_role", "*", "active = 1 AND (is_group = 0 OR id IN (SELECT role FROM z_user_role WHERE active = 1 AND user = ?))", "i", [$userId]);

            if($req->hasFormData()) {
                $organizationField = (new FormField("organization"))->in(array_column($this->getOrganizations($req), "id"));
                $organizationField->noSave = true;

                $formResult = $req->validateForm([
                    (new FormField("email"))->unique("z_user", "email", "id", $userId),
                    $organizationField,
                ]);

                if(is_array($req->getPost("organization"))) $formResult->addCustomError("organization", "in");

                $subformResult = $req->validateCED("roles", [
                    (new FormField("role"))->required()->in(array_column($roles, "id")),
                ]);

                $subPermissionForm = $req->validateCED("permissions", [
                    (new FormField("name"))->required()->length(3, 255),
                ]);

                $newEmail = $req->getPost("email");
                if(!empty($newEmail) && !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                    $formResult->addCustomError("email", "filter");
                }

                if($formResult->hasErrors || $subformResult->hasErrors || $subPermissionForm->hasErrors) {
                    return $res->formErrors($formResult->errors, $subformResult->errors, $subPermissionForm->errors);
                }

                $res->doCED("z_user_role", $subformResult, ["user" => $userId]);
                $res->doCED("z_user_permission", $subPermissionForm, ["user" => $userId]);
                $res->updateDatabase("z_user", "id", "i", $userId, $formResult);

                // After the roles CED, so the group membership it maintains is
                // the last word on which group the organization contributes.
                if(array_key_exists("organization", $req->getPost())) {
                    $this->applyOrganization($userId, $req->getPost("organization"));
                }

                logger(Logger::ZUBZET)->info(LogEventType::ACCOUNT_UPDATED, [
                    "userId" => $userId,
                    "email" => $email,
                ]);

                return $res->success();
            }

            $organizations = $this->getOrganizations($req);

            return $res->render("administration/edit_user.php", [
                "users" => $this->makeFood($req->getModel("z_user")->getUserList(), "id", "email"),
                "roles" => $this->makeFood($roles, "id", "name"),
                "user_permissions" => $this->makeCEDFood($req->getModel("z_general")->getTableWhere("z_user_permission", "*", "active = 1 AND user = ?", "i", [$userId]), ["name"]),
                "user_roles" => $this->makeCEDFood($req->getModel("z_user")->getRoles($userId), ["role"]),
                "organizations" => $this->makeFood($organizations, "id", "name"),
                "organizationId" => in_array($user["organizationId"], array_column($organizations, "id")) ? $user["organizationId"] : "",
                "result" => "success",
                "email" => $user["email"],
                "userId" => $userId,
                "hasTwoFactor" => User::byId($userId)?->hasTwoFactor() ?? false,
            ]);
        }

        // Action for logging in as someone else
        public function action_login_as(Request $req, Response $res) {
            // A GET that switches the user, so a link on another site must not reach it
            $req->csrfBlockAdditionalMethod("GET", "HEAD");
            $req->checkPermission(BuiltInPermission::ADMIN_SU);

            // The impersonated session is checked against its own user, so the switch is the admin's last check
            $req->requireFreshTwoFactor();

            $userId = $req->getParameters(0, 1);
            if(empty($userId) && $userId !== '0') return;

            // The admin may state a reason; the column takes 255 characters
            $reason = $req->getGet("reason", "");
            $reason = is_string($reason) ? trim($reason) : "";
            if(empty($reason)) $reason = "z-admin impersonation";

            $res->loginAs($userId, $req->getRequestingUser()->execUserId, reason: mb_substr($reason, 0, 255));
            return $res->rerouteUrl();
        }


        public function action_groups(Request $req, Response $res) {
            $req->checkPermission(BuiltInPermission::ADMIN_GROUPS_LIST);

            return $res->render("administration/groups.php", [
                "groups" => model("z_general")->getGroups(),
            ]);
        }

        public function action_organization(Request $req, Response $res) {
            $action = $req->getParameters(0, 1);
            $target = $req->getParameters(1, 1);

            // The invitation is for someone without an account, so no login
            if("invitation" === $action) {
                $invite = empty($target) ? null : model("z_organization")->getInviteByToken($target);
                $invitedOrganization = is_null($invite) ? null : Organization::byId($invite["organizationId"]);

                // Unknown, expired, its organization is gone or the address has an account by now
                if(is_null($invitedOrganization) || !db()->checkIfUnique("z_user", "email", $invite["email"])) {
                    return zubzet()->executePath(["error", "404"]);
                }

                return $res->render("administration/organization_invitation", [
                    "invite" => $invite,
                    "organizationName" => $invitedOrganization->name(),
                ], "layout/min_layout.php");
            }

            if(!user()->isLoggedIn) return $res->reroute(["login", "index"]);

            $organization = is_null(user()->orgId) ? null : Organization::byId(user()->orgId);

            return $res->render("administration/organization.php", [
                "organization" => $organization,
            ]);
        }

        // Action for the role configuration page
        public function action_roles(Request $req, Response $res) {
            $req->checkPermission(BuiltInPermission::ADMIN_ROLES_LIST);

            $roleId = $req->getParameters(0, 1);

            if($req->isAction("create")) {
                $req->checkPermission(BuiltInPermission::ADMIN_ROLES_CREATE);
                $rid = $req->getModel("z_user")->createRole();
                return $res->generateRest(["roleId" => $rid]);
            }

            if(empty($roleId) && $roleId !== "0") {
                return $res->render("administration/role_select.php", [
                    "roles" => $req->getModel("z_general")->getTableWhere("z_role", "*", "active = ? AND is_group = 0", "i", [1]),
                ]);
            }

            $req->checkPermission(BuiltInPermission::ADMIN_ROLES_EDIT);
            $role = $req->getModel("z_general")->getTableWhere("z_role", "*", "id = ? AND is_group = 0 AND active = 1", "i", [$roleId])[0] ?? null;

            if(!$role) return $res->error("Role not found");

            if($req->isAction("delete")) {
                $req->checkPermission(BuiltInPermission::ADMIN_ROLES_DELETE);
                $req->getModel("z_user")->deactivateRole($roleId);
                return $res->success();
            }

            if($req->hasFormData()) {
                $name = $req->getPost("name");
                if(is_string($name)) $name = trim($name);

                $formResult = $req->validateForm([
                    (new FormField("name"))->required()->length(3, 100)->unique("z_role", "name", "id", $roleId),
                    (new FormField("is_org_assignable"))->required()->in(["0", "1"]),
                ], ["name" => $name, "is_org_assignable" => $req->getPost("is_org_assignable")]);
                $subformResult = $req->validateCED("permissions", [
                    (new FormField("name"))->required()->length(3, 255),
                ]);

                if($subformResult->hasErrors || $formResult->hasErrors) {
                    return $res->formErrors($subformResult->errors, $formResult->errors);
                }

                $res->doCED("z_role_permission", $subformResult, ["role" => $roleId]);
                $res->updateDatabase("z_role", "id", "i", $roleId, $formResult);
                return $res->success();
            }

            return $res->render("administration/roles.php", [
                "name" => $role["name"],
                "isOrgAssignable" => (bool) $role["is_org_assignable"],
                "permissions" => $this->makeCEDFood($req->getModel("z_general")->getTableWhere("z_role_permission", "*", "active = 1 AND role = ?", "i", [$roleId]), ["name"]),
            ]);
        }

        // The profile page of the requesting user, open to every login rather than to admins
        public function action_profile(Request $req, Response $res) {
            $account = user()->isLoggedIn ? User::byId(user()->userId) : null;
            if(is_null($account)) return zubzet()->executePath(["login", "index"]);

            return $res->render("administration/profile.php", [
                "account" => $account,
            ]);
        }

        // Action for creating an organization, optionally backed by a group
        public function action_add_organization(Request $req, Response $res) {
            $req->checkPermission(BuiltInPermission::ADMIN_ORGANIZATIONS_CREATE);

            if(!$req->hasFormData()) {
                return $res->render("administration/add_organization.php");
            }

            $name = $req->getPost("name");
            if(is_string($name)) $name = trim($name);

            $formResult = $req->validateForm([
                (new FormField("name"))->required()->length(3, 249),
                (new FormField("max_capacity"))->filter(FILTER_VALIDATE_INT)->range(1, 1000000),
            ], ["name" => $name, "max_capacity" => $req->getPost("max_capacity")]);

            if(is_array($name)) $formResult->addCustomError("name", "filter");

            if($formResult->hasErrors) {
                return $res->formErrors($formResult->errors);
            }

            $createGroup = "1" == $req->getPost("create_group");
            $groupName = $name . "_Group";

            if($createGroup && !db()->checkIfUnique("z_role", "name", $groupName)) {
                $formResult->addCustomError("create_group", "unique");
                return $res->formErrors($formResult->errors);
            }

            Organization::add($name, $createGroup, $groupName, $formResult->getValue("max_capacity"));

            return $res->success();
        }

        // Action for the organization configuration page
        public function action_organizations(Request $req, Response $res) {
            $req->checkPermission(BuiltInPermission::ADMIN_ORGANIZATIONS_LIST);

            $organizationId = $req->getParameters(0, 1);

            if(empty($organizationId) && $organizationId !== "0") {
                return $res->render("administration/organization_select.php", [
                    "organizations" => $this->getOrganizations($req),
                ]);
            }

            $req->checkPermission(BuiltInPermission::ADMIN_ORGANIZATIONS_EDIT);
            $organization = Organization::byId($organizationId);

            if(is_null($organization)) return $res->error("Organization not found");

            if($req->isAction("delete")) {
                $req->checkPermission(BuiltInPermission::ADMIN_ORGANIZATIONS_DELETE);
                $organization->remove();
                return $res->success();
            }

            if($req->hasFormData()) {
                $name = $req->getPost("name");
                if(is_string($name)) $name = trim($name);

                $formResult = $req->validateForm([
                    (new FormField("name"))->required()->length(3, 249),
                    (new FormField("max_capacity"))->filter(FILTER_VALIDATE_INT)->range(1, 1000000),
                ], ["name" => $name, "max_capacity" => $req->getPost("max_capacity")]);

                if(is_array($name)) $formResult->addCustomError("name", "filter");

                if($formResult->hasErrors) {
                    return $res->formErrors($formResult->errors);
                }

                // Only a group created by create_group follows the rename
                $group = $organization->getGroup();
                $renameGroup = !is_null($group)
                    && $group->name() === $organization->name() . "_Group"
                    && $name !== $organization->name();

                if($renameGroup && !db()->checkIfUnique("z_role", "name", $name . "_Group", "id", $group->id())) {
                    $formResult->addCustomError("name", "unique");
                    return $res->formErrors($formResult->errors);
                }

                if($renameGroup) $group->update($name . "_Group");
                $organization->updateName($name);
                $organization->updateMaxCapacity($formResult->getValue("max_capacity"));
                return $res->success();
            }

            return $res->render("administration/organizations.php", [
                "name" => $organization->name(),
                "maxCapacity" => $organization->maxCapacity(),
                "group" => $organization->getGroup(),
                "users" => $organization->getUsers(),
            ]);
        }

        public function action_database(Request $req, Response $res) {
            $req->checkPermission(BuiltInPermission::ADMIN_DATABASE);

            $table = $req->getParameters(0, 1);
            if(empty($table)) {
                return $res->render("database/tables.php", [
                    "status" => $req->getModel("z_adminDashboard")->getTableStatus(),
                ]);
            }

            $task = $req->getParameters(1, 1);

            // Find the current page
            $page = 1;
            if("page" == $task) $page = max(1, (int) $req->getParameters(2, 1));
            if("csv" == $task) $page = null;

            try {
                $table = $req->getModel("z_adminDashboard")->getRowStatus($table, $page);
            } catch(\InvalidArgumentException $e) {
                return zubzet()->executePath(["error", "404"]);
            }

            if("csv" == $task) {
                return $req->getModel("z_adminDashboard")->exportToCsv($table);
            }

            $paginationStart = max(1, min($page - 2, $table["totalPages"] - 4));
            $paginationEnd = min($table["totalPages"], $paginationStart + 4);

            return $res->render("database/rows.php", [
                "wideContent" => true,
                "pageLink" => "$table[name]/page/",
                "table" => $table,
                "page" => $page,
                "paginationStart" => $paginationStart,
                "paginationEnd" => $paginationEnd,
                "paginationNext" => min($table["totalPages"], $page + 1),
                "paginationLast" => max(1, $page - 1),
                "totalPages" => $table["totalPages"],
            ]);
        }

        private function getOrganizations(Request $req): array {
            return $req->getModel("z_general")->getTableWhere("z_organization", "*", "active = ?", "i", [1]);
        }

        private function applyOrganization(int|string $userId, ?string $organizationId): void {
            $user = User::byId($userId);
            if(is_null($user)) return;

            $organization = empty($organizationId) ? null : Organization::byId($organizationId);

            if($user->getField("organizationId") == $organization?->id()) return;

            $user->updateOrganization($organization);
        }
    }

?>
