<?php

    namespace Tests\Authentication\Permission;

    use RecursiveDirectoryIterator;
    use RecursiveIteratorIterator;
    use ReflectionClass;
    use Tests\TestCase;
    use ZubZet\Framework\Authentication\Permission\BuiltInPermission;

    class BuiltInPermissionTest extends TestCase {

        public function testEveryConstantIsCheckedByTheFramework(): void {
            $source = $this->frameworkSource();

            foreach(array_keys($this->constants()) as $name) {
                $this->assertStringContainsString("BuiltInPermission::$name", $source, "The framework never uses BuiltInPermission::$name");
            }
        }

        // A built-in permission spelled out again would not follow a rename of its constant
        public function testTheFrameworkChecksNoBuiltInPermissionByItsName(): void {
            preg_match_all('/checkPermission\(\s*["\']([^"\']+)["\']/', $this->frameworkSource(), $matches);

            $this->assertSame([], array_values(array_intersect($matches[1], $this->constants())));
        }

        public function testNamesAreUnique(): void {
            $this->assertSame(array_values($this->constants()), array_values(array_unique($this->constants())));
        }

        private function constants(): array {
            return (new ReflectionClass(BuiltInPermission::class))->getConstants();
        }

        private function frameworkSource(): string {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(FRAMEWORK_ROOT . "/src", RecursiveDirectoryIterator::SKIP_DOTS));

            $source = "";
            foreach($files as $file) {
                if($file->getExtension() !== "php" || $file->getFilename() === "BuiltInPermission.php") continue;
                $source .= file_get_contents($file->getPathname());
            }

            return $source;
        }
    }

?>
