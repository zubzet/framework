<?php

    namespace ZubZet\Tooling\AutomatedChanges\V1_3_0;

    class ReturnInView {

        // A return outside of any function body, which since 1.3.0 ends the whole view
        public static function lines(string $source, string $file): array {
            // Plain php files in the views folder are no views, a partial may return a closure
            if(!str_ends_with($file, ".blade.php")) return [];

            $lines = [];

            // Per open brace: does it open a function body
            $blocks = [];
            $functionPending = false;

            foreach(token_get_all($source) as $token) {
                $id = is_array($token) ? $token[0] : $token;

                if(T_FUNCTION === $id) $functionPending = true;
                if(";" === $id) $functionPending = false;

                if("{" === $id || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id) {
                    $blocks[] = "{" === $id && $functionPending;
                    $functionPending = false;
                }
                if("}" === $id) array_pop($blocks);

                if(T_RETURN === $id && !in_array(true, $blocks, true)) $lines[] = $token[2];
            }

            return $lines;
        }
    }
?>
