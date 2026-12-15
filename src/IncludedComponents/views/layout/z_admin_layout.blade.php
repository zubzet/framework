@php
    use ZubZet\Framework\Authentication\Permission\BuiltInPermission;
@endphp

<!doctype html>
<html class="no-js" lang="en">
    <head>
        <link rel="icon" type="image/png" href="<?= $opt["root"]; ?>assets/img/favicon.png">
        <meta charset="utf-8" />
        <title><?= $opt["title"]; ?></title>
        <meta http-equiv="x-ua-compatible" content="ie=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <x-zubzet::head :opt="$opt"/>
        @yield("head")

        <style>
            .wrapper {
                display: flex;
                margin: 0px;
            }

            .sidebar {
                border-right: 1px solid black;
                padding: 4px;
                background-color: #202020;
                color: #fff;
            }

            .nav-item i {
                width: 32px;
                margin: 3px;
            }

            .content {
                margin-left: auto;
                margin-right: auto;
                max-width: 1000px;
            }

            .content-wrapper {
                border-top: 10px #202020 solid;
                flex-grow: 1;
            }

            #logo, #logo-easter-egg {
                font-family: 'Arial Black', sans-serif;
            }

            #logo-easter-egg {
                display: inline-block;
                animation: easter-egg 6s infinite ease-in-out;
                text-shadow: 0 0 4px #fff, 0 0 10px #00DEFF, 0 0 18px #ff00ea;
            }

            @keyframes easter-egg {
                0% {
                    color: orange;
                    transform: rotate(-12deg) scale(1);
                    translate:   0px   0px;
                }

                25% {
                    color: cyan;
                    transform: rotate(8deg) scale(1.1);
                    translate: 18px -10px;
                }

                50% {
                    color: DeepPink;
                    transform: rotate(0deg) scaleX(-1.15) scaleY(1.15);
                    translate: -15px 10px;
                }

                75% {
                    color: yellow;
                    transform: rotate(-8deg) scale(1.1);
                    translate: 10px 12px;
                }

                100% {
                    color: orange;
                    transform: rotate(-12deg) scale(1);
                    translate: 0px 0px;
                }
            }

            @media(min-width: 992px) {
                .sidebar {
                    min-height: 100vh;
                }
            }
        </style>
    </head>
    <body>
        <div class="container-fluid">
            <div class="row">
                <div class="sidebar col-12 col-lg-3 col-xl-2">
                    <a href="<?= "$opt[root]z" ?>" class="text-decoration-none text-reset">
                        <div class="text-center my-4 font-weight-bold">
                            <h1 id="logo">
                                ZubZet
                            </h1>
                            <h1 class="d-none" id="logo-easter-egg">
                                ZubZet
                            </h1>
                        </div>
                    </a>

                    <button class="btn btn-primary btn-block mb-2 d-lg-none" data-toggle="collapse" data-target="#navbar">
                        <i class="fa fa-bars"></i>
                    </button>

                    <div id="navbar" class="collapse show">
                        <h2 class="mt-4 mb-2 pl-1 font-weight-bold h5">
                            <i class="fa fa-fw fa-arrow-circle-o-right"></i>
                            <?= e(__("admin.nav.application")) ?>
                        </h2>
                        <div class="list-group mb-1">
                            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_DATABASE)) { ?>
                                <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-database" href="<?= $opt["root"]; ?>z/database">
                                    <i class="fa fa-fw fa-database"></i>
                                    <?= e(__("admin.nav.database")) ?>
                                </a>
                            <?php } ?>
                            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_MAINTENANCE)) { ?>
                                <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-maintenance" href="<?= $opt["root"]; ?>z/maintenance">
                                    <i class="fa fa-fw fa-wrench"></i>
                                    <?= e(__("admin.nav.maintenance")) ?>
                                </a>
                            <?php } ?>
                        </div>

                        <h2 class="mt-4 mb-2 pl-1 font-weight-bold h5">
                            <i class="fa fa-fw fa-arrow-circle-o-right"></i>
                            <?= e(__("admin.nav.users_and_roles")) ?>
                        </h2>
                        <div class="list-group mb-1">
                            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_USER_EDIT)) { ?>
                                <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-edit-user" href="<?= $opt["root"]; ?>z/edit_user">
                                    <i class="fa fa-fw fa-user-edit"></i>
                                    <?= e(__("admin.nav.edit_user")) ?>
                                </a>
                            <?php } ?>
                            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_USER_ADD)) { ?>
                                <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-add-user" href="<?= $opt["root"]; ?>z/add_user">
                                    <i class="fa fa-fw fa-user-plus"></i>
                                    <?= e(__("admin.nav.add_user")) ?>
                                </a>
                            <?php } ?>
                            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_ROLES_LIST)) { ?>
                                <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-roles" href="<?= $opt["root"]; ?>z/roles">
                                    <i class="fa fa-fw fa-user-tag"></i>
                                    <?= e(__("admin.nav.roles")) ?>
                                </a>
                            <?php } ?>
                            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_GROUPS_LIST)) { ?>
                                <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-groups" href="<?= $opt["root"]; ?>z/groups">
                                    <i class="fa fa-fw fa-user-friends"></i>
                                    <?= e(__("admin.nav.groups")) ?>
                                </a>
                            <?php } ?>
                            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_ORGANIZATIONS_LIST)) { ?>
                                <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-organizations" href="<?= $opt["root"]; ?>z/organizations">
                                    <i class="fa fa-fw fa-building"></i>
                                    <?= e(__("admin.nav.organizations")) ?>
                                </a>
                            <?php } ?>
                            <?php if($opt["user"]->checkPermission(BuiltInPermission::ADMIN_ORGANIZATIONS_CREATE)) { ?>
                                <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-add-organization" href="<?= $opt["root"]; ?>z/add_organization">
                                    <i class="fa fa-fw fa-plus-circle"></i>
                                    <?= e(__("admin.nav.add_organization")) ?>
                                </a>
                            <?php } ?>
                        </div>

                        <h2 class="mt-4 mb-2 pl-1 font-weight-bold h5">
                            <i class="fa fa-fw fa-arrow-circle-o-right"></i>
                            <?= e(__("admin.nav.other")) ?>
                        </h2>
                        <div class="list-group mb-1">
                            <?php if($opt["user"]->checkPermission(BuiltInPermission::ORGANIZATION_MANAGE)) { ?>
                                <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-organization" href="<?= $opt["root"]; ?>z/organization">
                                    <i class="fa fa-fw fa-building"></i>
                                    <?= e(__("admin.nav.organization")) ?>
                                </a>
                            <?php } ?>
                            <a class="list-group-item list-group-item-dark list-group-item-action nav-item" data-test="btn-profile" href="<?= $opt["root"]; ?>z/profile">
                                <i class="fa fa-fw fa-user"></i>
                                <?= e(__("admin.nav.profile")) ?>
                            </a>
                            <a class="list-group-item list-group-item-dark list-group-item-action nav-item" href="<?= $opt["root"]; ?>">
                                <i class="fa fa-fw fa-arrow-left"></i>
                                <?= e(__("admin.nav.back")) ?>
                            </a>
                            <a class="list-group-item list-group-item-dark list-group-item-action nav-item" href="<?= $opt["root"]; ?>login/logout">
                                <i class="fa fa-fw fa-sign-out-alt"></i>
                                <?= e(__("admin.nav.logout")) ?>
                            </a>
                        </div>
                    </div>
                </div>
                <div class="content<?= ($opt["wideContent"] ?? false) ? "-fluid" : "" ?> pb-2 pt-2 col-lg-9 col-xl-10">
                    @yield("content")
                </div>
            </div>
        </div>

        <x-zubzet::body :opt="$opt"/>

        <script>
            $(() => {
                const mql = window.matchMedia("(max-width: 992px)");
                if(mql.matches) $("#navbar").removeClass("show");
                mql.addEventListener("change", (e) => {
                    if(!e.matches) $("#navbar").addClass("show");
                });
            })

            $(document).on("keydown", function(e) {
                if(!e.ctrlKey || e.key != "j") return;
                e.preventDefault();

                $("#logo-easter-egg").toggleClass("d-none");
                $("#logo").toggleClass("d-none");

                localStorage.setItem(
                    "z_admin_logo_visible",
                    $("#logo").hasClass("d-none"),
                );
            });

            $(() => {
                if("true" == localStorage.getItem("z_admin_logo_visible")) {
                    $("#logo-easter-egg").removeClass("d-none");
                    $("#logo").addClass("d-none");
                }
            });
        </script>
    </body>
</html>
