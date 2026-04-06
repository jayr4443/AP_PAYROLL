<?php

namespace Core;

class Controller
{
    protected function view($path, $data = [])
    {
        extract($data);
        require __DIR__ . "/../views/$path.php";
    }
}