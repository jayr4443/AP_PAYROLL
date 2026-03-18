<?php
class Response
{
    public static function success($message, $data = [])
    {
        echo json_encode([
            'status' => 'success',
            'message' => $message,
            'data' => $data
        ]);
        exit;
    }

    public static function error($message, $data = [])
    {
        echo json_encode([
            'status' => 'error',
            'message' => $message,
            'data' => $data
        ]);
        exit;
    }

    public static function json($data)
    {
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
}
?>