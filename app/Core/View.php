<?php

namespace App\Core;

class View
{
    public static function render($view, $params = [], $layout = null)
    {
        foreach ($params as $key => $value) {
            $$key = $value;
        }
        
        ob_start();
        include __DIR__ . "/../../views/$view.php";
        $content = ob_get_clean();

        if ($layout) {
            ob_start();
            $layoutPath = __DIR__ . "/../../views/layout/$layout.php";
            if (file_exists($layoutPath)) {
                include $layoutPath;
            } else {
                echo $content;
            }
            return ob_get_clean();
        }

        return $content;
    }
}
