<?php

    namespace ZubZet\Tooling\Version;

    use ZubZet\Tooling\AutomatedChanges\V1_3_0\CodeAfterRender;
    use ZubZet\Tooling\AutomatedChanges\V1_3_0\EndOfRequestCatch;
    use ZubZet\Tooling\AutomatedChanges\V1_3_0\ReturnInView;
    use ZubZet\Tooling\Modifiers\ComposerModifier;
    use ZubZet\Tooling\Modifiers\FileContent;
    use ZubZet\Tooling\Modifiers\Folder;
    use ZubZet\Tooling\Modifiers\IncludedFile;
    use ZubZet\Tooling\Modifiers\JsonModifier;
    use ZubZet\Tooling\Modifiers\MatchingModifier;
    use ZubZet\Tooling\Modifiers\RemoveFile;
    use ZubZet\Tooling\Modifiers\SettingsIni;
    use ZubZet\Tooling\Modifiers\ViewMigration;
    use ZubZet\Tooling\ReleaseState;
    use ZubZet\Tooling\Version\BaseVersion;

    class V1_3_0 extends BaseVersion implements VersionInterface {

        public string $stability = ReleaseState::Stable;

        public function upgrade(): bool {
            // The 1.3.0 migrations need MariaDB 11.7 or newer
            // Matches "mariadb:" followed by a version tag starting with 5, 10 or 11.0 to 11.6, including its digest
            $outdatedMariaDb = '/mariadb:(?:5|10|11\.[0-6])\b[\w.\-@:]*/';

            $database = new FileContent($this, "mariadb-docker");
            $database->optionalIfNotFound();
            $database->find("docker-compose-base.yml", "packaging");
            $database->shouldChangeIfPattern($outdatedMariaDb);
            $database->automateChange(function(string $content) use ($outdatedMariaDb): string {
                return preg_replace($outdatedMariaDb, "mariadb:11.8", $content);
            });
            $database->demandChange([
                "ZubZet 1.3.0 requires MariaDB 11.7 or newer.",
                "Upgrade the database server before applying the migrations of this release.",
                "",
                "Documentation: https://zubzet.com/docs/v1.3.0/setup/upgrade/1.2.0-to-1.3.0/",
            ]);

            // ZubZet 1.3.0 replaces the return-type view renderer with the Katana
            // Blade engine. Convert every legacy view and layout to .blade.php.
            $views = new ViewMigration($this, "blade-view-migration");
            $views->from(["./app/Views"]);
            $views->migrate();

            // A return the conversion kept from a head or body closure now ends the whole view, the layout is lost
            $viewReturn = new MatchingModifier($this, "view-return");
            $viewReturn->from(["./app/Views"]);
            $viewReturn->matchFileByFile(
                [ReturnInView::class, "lines"],
                [
                    "A return in a view ends the whole view since 1.3.0, the layout around it is no longer rendered.",
                    "In the old head or body closure it only ended that closure. Put the rest in an else branch instead.",
                ]
            );
            $viewReturn->warn();

            // The framework ends a request by throwing EndOfRequest (an \Error) instead of calling exit
            // A controller is where a request ends, so every catch of Throwable or Error in one is affected,
            // elsewhere only those whose own try block visibly ends the request
            $everyTry = fn(string $file): bool => str_ends_with($file, "Controller.php");
            $endOfRequestMessage = [
                "ZubZet 1.3.0 ends a request by throwing ZubZet\\Framework\\Message\\EndOfRequest instead of calling exit.",
                "A catch of \\Throwable or \\Error also catches that end (\$res->render(), success(), \$req->checkPermission(), ...) and the action keeps running.",
                "Catch \\Exception instead, or add this in front: catch(\\ZubZet\\Framework\\Message\\EndOfRequest \$end) { throw \$end; }",
            ];

            $endOfRequestDetection = new MatchingModifier($this, "end-of-request-catch-detection");
            $endOfRequestDetection->from(["./app"]);
            $endOfRequestDetection->matchFileByFile(
                fn(string $content, string $file) => EndOfRequestCatch::lines($content, $everyTry($file)),
                $endOfRequestMessage,
            );

            $endOfRequestFiles = array_values(array_unique(array_map(
                fn($issue) => $issue->file,
                $endOfRequestDetection->getIssues(),
            )));

            // Narrowing the catch to \Exception is offered as an automated change
            foreach($endOfRequestFiles as $file) {
                $narrowed = EndOfRequestCatch::withException(file_get_contents($file), $everyTry($file));
                if($narrowed === file_get_contents($file)) continue;

                $fileContent = new FileContent($this, "end-of-request-catch-" . basename($file));
                $fileContent->find(basename($file), dirname($file));
                $fileContent->shouldChangeIfIncludes("catch");
                $fileContent->automateChange(fn(string $content): string => EndOfRequestCatch::withException($content, $everyTry($file)));
                $fileContent->demandChange($endOfRequestMessage);
            }

            // What the automated change cannot narrow (a catch of nothing but \Error) is left to review
            $endOfRequestCatch = new MatchingModifier($this, "end-of-request-catch");
            $endOfRequestCatch->from(["./app"]);
            $endOfRequestCatch->matchFileByFile(
                fn(string $content, string $file) => EndOfRequestCatch::lines(
                    EndOfRequestCatch::withException($content, $everyTry($file)),
                    $everyTry($file),
                ),
                $endOfRequestMessage,
            );
            $endOfRequestCatch->warn();

            // render() ends the request now, whatever an action did after it no longer runs
            $codeAfterRender = new MatchingModifier($this, "code-after-render");
            $codeAfterRender->from(["./app"]);
            $codeAfterRender->matchFileByFile(
                [CodeAfterRender::class, "lines"],
                [
                    "ZubZet 1.3.0 ends the request in \$res->render() and view(), like \$res->success() does.",
                    "Something still depends on this call: code after it no longer runs, a loop stops after the first view,",
                    "and output captured with ob_start() is not handed back.",
                    "An action may hold several render() calls, e.g. one per permission, as long as only one of them runs",
                    "and nothing is expected to happen after it. Put views together with Blade (@include, components).",
                ]
            );
            $codeAfterRender->warn();

            // New settings with their framework defaults, environment variables only override settings that exist in the ini
            $newSettings = new SettingsIni($this, "new-settings");
            $newSettings->addProperty("health_endpoint_enabled", "true");
            $newSettings->addProperty("signup_disabled", "false");
            // Generated per app, so a key nobody replaced is not shared between apps
            $newSettings->addProperty("encryption_key", bin2hex(random_bytes(32)));
            $newSettings->addProperty("two_factor_challenge_seconds", "60");
            $newSettings->addProperty("two_factor_freshness_seconds", "90");
            $newSettings->addProperty("two_factor_tries", "3");
            $newSettings->addProperty("session_last_used_throttle_seconds", "60");
            $newSettings->addProperty("db_max_retries", "3");
            $newSettings->addProperty("db_wait_attempts", "10");
            $newSettings->addProperty("db_wait_delay", "3");
            $newSettings->addProperty("db_ssl", "false");
            $newSettings->addProperty("db_persistent", "false");
            $newSettings->addProperty("dbport", "");
            $newSettings->addProperty("fallback_locales", "en");
            $newSettings->addProperty("modules", "");
            $newSettings->addProperty("csrf_allow", "same-origin");
            $newSettings->addProperty("csrf_trusted_origins", "");
            $newSettings->addProperty("csrf_blocked_origins", "");
            $newSettings->save();

            // App-local copies of Z.js are outdated, the framework serves the current one itself
            $zJsCopies = new RemoveFile($this, "remove-app-z-js");
            $zJsCopies->from([
                "./webroot/assets/js/Z.js",
                "./assets/js/Z.js",
            ]);

            // db:status flipped its exit code, find() alone would also search vendor/ and node_modules/
            if(is_file("package.json")) {
                $dbStatus = new FileContent($this, "db-status-exit-code");
                $dbStatus->optional();
                $dbStatus->find("package.json");
                $dbStatus->shouldChangeIfIncludes("db:status");
                $dbStatus->demandChange([
                    "ZubZet 1.3.0 flips the exit code of db:status: 0 while the migration table is unlocked, 1 while it is locked.",
                    "A script that relied on the inverted exit code has to be flipped, e.g. \"db:status && db:migrate\" now migrates only while unlocked.",
                ]);
            }

            // The project script forwards to the framework's scripts/project.sh, which drives the Docker stack
            $projectScript = new IncludedFile($this, "project-script");
            $projectScript->executable();
            $projectScript->from("project");
            $projectScript->to("./");

            // The package.json scripts go through ./project now, changed scripts are kept as they are
            $packageScripts = new JsonModifier($this, "package-json-project-script");
            $packageScripts->optional();
            $packageScripts->from("package.json");
            $packageScripts->modify(function(array $data): ?array {
                // The scripts as the 1.2.0 template shipped them
                $oldScripts = [
                    "start" => "rm -f composer.lock && npm install && npm run docker-compose -- up --remove-orphans --build -d && docker exec application composer install && npm run seed && npm run info",
                    "stop" => "npm run docker-compose -- down -v",
                    "shell" => "docker exec -it application bash",
                    "seed" => "docker exec application php index.php db:seed",
                    "info" => "docker exec application php index.php info:startup --pwd \"$(pwd)\"",
                    "tests" => "env -u ELECTRON_RUN_AS_NODE cypress run --project tests",
                    "cypress" => "cypress open --project tests",
                ];

                // The scripts as the 1.3.0 template ships them
                $newScripts = [
                    "start" => "./project start",
                    "stop" => "./project stop",
                    "shell" => "./project shell",
                    "seed" => "./project db:seed",
                    "info" => "./project info:startup --pwd \"$(pwd)\"",
                    "tests" => "env -u ELECTRON_RUN_AS_NODE ./project tests",
                    "cypress" => "./project cypress",
                ];

                foreach($oldScripts as $name => $oldScript) {
                    if($oldScript !== ($data["scripts"][$name] ?? null)) continue;
                    $data["scripts"][$name] = $newScripts[$name];
                }

                return $data;
            });

            // The 1.2.0 upgrade added two VSCode tasks that start and stop the dev environment
            $tasksFile = ".vscode/tasks.json";
            $tasks = is_file($tasksFile) ? json_decode(file_get_contents($tasksFile), true) : null;
            if(is_array($tasks)) {
                $tasks["tasks"] = array_values(array_filter(
                    $tasks["tasks"] ?? [],
                    fn($task) => !in_array($task["label"] ?? null, [
                        "Start Dev Environment", "Stop Dev Environment"
                    ]),
                ));

                // Nothing but the version is left, so the file goes
                if(empty($tasks["tasks"]) && empty(array_diff_key($tasks, ["version" => true, "tasks" => true]))) {
                    $vscodeTasks = new RemoveFile($this, "remove-vscode-tasks");
                    $vscodeTasks->from($tasksFile);
                } else {
                    $vscodeTasks = new JsonModifier($this, "remove-vscode-tasks");
                    $vscodeTasks->from($tasksFile);
                    $vscodeTasks->modify(fn() => $tasks);
                }
            }

            $vscodeFolder = new Folder($this, "remove-vscode-folder");
            $vscodeFolder->shouldNotExistIfEmpty(".vscode");

            // Uploads land in the webroot, the .htaccess keeps uploaded php files from running
            $uploadFolder = new Folder($this, "upload-folder");
            $uploadFolder->shouldExist(["webroot/uploads"]);

            $uploadProtection = new IncludedFile($this, "upload-folder-htaccess");
            $uploadProtection->from("uploads/.htaccess");
            $uploadProtection->to("webroot/uploads");

            // Upgrade composer dependencies (pulls in the Katana-backed framework).
            $composer = new ComposerModifier($this, "composer");
            $composer->upgradeToCurrentVersion();

            return true;
        }
    }

?>
