@php
    use ZubZet\Framework\Authentication\Permission\BuiltInPermission;
@endphp

@extends($layout)

@section("content")
    <div class="content">
        <h2 class="mb-3"><?= e(__("admin.dashboard.title")) ?></h2>

        <h2 class="mt-4 mb-2 pl-1 font-weight-bold h5">
            <i class="fa fa-fw fa-arrow-circle-o-right"></i>
            <?= e(__("admin.nav.application")) ?>
        </h2>
        <div class="row">
            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_DATABASE)) { ?>
                <div class="col-12 col-sm-6 col-md-3 mb-3">
                    <a href="<?= "$opt[root]z/database" ?>" data-test="dash-database" class="card shadow-sm h-100 text-decoration-none text-muted">
                        <div class="card-body d-flex align-items-center justify-content-center py-5">
                            <i class="fa fa-database fa-4x"></i>
                        </div>
                    </a>
                </div>
            <?php } ?>
            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_MAINTENANCE)) { ?>
                <div class="col-12 col-sm-6 col-md-3 mb-3">
                    <a href="<?= "$opt[root]z/maintenance" ?>" data-test="dash-maintenance" class="card shadow-sm h-100 text-decoration-none text-muted">
                        <div class="card-body d-flex align-items-center justify-content-center py-5">
                            <i class="fa fa-wrench fa-4x"></i>
                        </div>
                    </a>
                </div>
            <?php } ?>
        </div>

        <h2 class="mt-4 mb-2 pl-1 font-weight-bold h5">
            <i class="fa fa-fw fa-arrow-circle-o-right"></i>
            <?= e(__("admin.nav.users_and_roles")) ?>
        </h2>
        <div class="row">
            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_USER_EDIT)) { ?>
                <div class="col-12 col-sm-6 col-md-3 mb-3">
                    <a href="<?= "$opt[root]z/edit_user" ?>" data-test="dash-edit-user" class="card shadow-sm h-100 text-decoration-none text-muted">
                        <div class="card-body d-flex align-items-center justify-content-center py-5">
                            <i class="fa fa-user-edit fa-4x"></i>
                        </div>
                    </a>
                </div>
            <?php } ?>
            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_USER_ADD)) { ?>
                <div class="col-12 col-sm-6 col-md-3 mb-3">
                    <a href="<?= "$opt[root]z/add_user" ?>" data-test="dash-add-user" class="card shadow-sm h-100 text-decoration-none text-muted">
                        <div class="card-body d-flex align-items-center justify-content-center py-5">
                            <i class="fa fa-user-plus fa-4x"></i>
                        </div>
                    </a>
                </div>
            <?php } ?>
            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_ROLES_LIST)) { ?>
                <div class="col-12 col-sm-6 col-md-3 mb-3">
                    <a href="<?= "$opt[root]z/roles" ?>" data-test="dash-roles" class="card shadow-sm h-100 text-decoration-none text-muted">
                        <div class="card-body d-flex align-items-center justify-content-center py-5">
                            <i class="fa fa-user-tag fa-4x"></i>
                        </div>
                    </a>
                </div>
            <?php } ?>
            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_GROUPS_LIST)) { ?>
                <div class="col-12 col-sm-6 col-md-3 mb-3">
                    <a href="<?= "$opt[root]z/groups" ?>" data-test="dash-groups" class="card shadow-sm h-100 text-decoration-none text-muted">
                        <div class="card-body d-flex align-items-center justify-content-center py-5">
                            <i class="fa fa-user-friends fa-4x"></i>
                        </div>
                    </a>
                </div>
            <?php } ?>
            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_ORGANIZATIONS_LIST)) { ?>
                <div class="col-12 col-sm-6 col-md-3 mb-3">
                    <a href="<?= "$opt[root]z/organizations" ?>" data-test="dash-organizations" class="card shadow-sm h-100 text-decoration-none text-muted">
                        <div class="card-body d-flex align-items-center justify-content-center py-5">
                            <i class="fa fa-building fa-4x"></i>
                        </div>
                    </a>
                </div>
            <?php } ?>
            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_ORGANIZATIONS_CREATE)) { ?>
                <div class="col-12 col-sm-6 col-md-3 mb-3">
                    <a href="<?= "$opt[root]z/add_organization" ?>" data-test="dash-add-organization" class="card shadow-sm h-100 text-decoration-none text-muted">
                        <div class="card-body d-flex align-items-center justify-content-center py-5">
                            <i class="fa fa-plus-circle fa-4x"></i>
                        </div>
                    </a>
                </div>
            <?php } ?>
        </div>

        <h2 class="mt-4 mb-2 pl-1 font-weight-bold h5">
            <i class="fa fa-fw fa-arrow-circle-o-right"></i>
            <?= e(__("admin.nav.other")) ?>
        </h2>
        <div class="row">
            <?php if($opt["user"]->checkPermission(BuiltInPermission::ORGANIZATION_MANAGE)) { ?>
                <div class="col-12 col-sm-6 col-md-3 mb-3">
                    <a href="<?= "$opt[root]z/organization" ?>" data-test="dash-organization" class="card shadow-sm h-100 text-decoration-none text-muted">
                        <div class="card-body d-flex align-items-center justify-content-center py-5">
                            <i class="fa fa-building fa-4x"></i>
                        </div>
                    </a>
                </div>
            <?php } ?>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <a href="<?= "$opt[root]z/profile" ?>" data-test="dash-profile" class="card shadow-sm h-100 text-decoration-none text-muted">
                    <div class="card-body d-flex align-items-center justify-content-center py-5">
                        <i class="fa fa-user fa-4x"></i>
                    </div>
                </a>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <a href="<?= "$opt[root]" ?>" data-test="dash-back" class="card shadow-sm h-100 text-decoration-none text-muted">
                    <div class="card-body d-flex align-items-center justify-content-center py-5">
                        <i class="fa fa-arrow-left fa-4x"></i>
                    </div>
                </a>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <a href="<?= "$opt[root]login/logout" ?>" data-test="dash-logout" class="card shadow-sm h-100 text-decoration-none text-muted">
                    <div class="card-body d-flex align-items-center justify-content-center py-5">
                        <i class="fa fa-sign-out-alt fa-4x"></i>
                    </div>
                </a>
            </div>
        </div>
    </div>
@endsection
