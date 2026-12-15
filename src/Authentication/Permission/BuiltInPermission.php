<?php

    namespace ZubZet\Framework\Authentication\Permission;

    /**
     * The names of the permissions the framework checks itself, usable wherever a permission name is accepted
     * ($req->checkPermission(), $user->checkPermission(), permissionsAdd(), hasAccessAll(), ...)
     */
    final class BuiltInPermission {

        // Z-Admin panel
        public const ADMIN_PANEL = "admin.panel";
        public const ADMIN_USER_LIST = "admin.user.list";
        public const ADMIN_USER_ADD = "admin.user.add";
        public const ADMIN_USER_EDIT = "admin.user.edit";
        public const ADMIN_GROUPS_LIST = "admin.groups.list";
        public const ADMIN_ROLES_LIST = "admin.roles.list";
        public const ADMIN_ROLES_CREATE = "admin.roles.create";
        public const ADMIN_ROLES_EDIT = "admin.roles.edit";
        public const ADMIN_ROLES_DELETE = "admin.roles.delete";
        public const ADMIN_ORGANIZATIONS_LIST = "admin.organizations.list";
        public const ADMIN_ORGANIZATIONS_CREATE = "admin.organizations.create";
        public const ADMIN_ORGANIZATIONS_EDIT = "admin.organizations.edit";
        public const ADMIN_ORGANIZATIONS_DELETE = "admin.organizations.delete";
        public const ADMIN_MAINTENANCE = "admin.maintenance";
        public const ADMIN_DATABASE = "admin.database";
        public const ADMIN_SU = "admin.su";

        // Organization management of the own organization
        public const ORGANIZATION_MANAGE = "z.organization.manage";
        public const ORGANIZATION_RENAME = "z.organization.rename";
        public const ORGANIZATION_INVITE = "z.organization.invite";
        public const ORGANIZATION_INVITE_EMAIL = "z.organization.invite.email";
        public const ORGANIZATION_ROLES = "z.organization.roles";
        public const ORGANIZATION_REMOVE = "z.organization.remove";
        public const ORGANIZATION_DELETE = "z.organization.delete";

        private function __construct() {}

    }
