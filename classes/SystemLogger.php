<?php

class Logger 
{
    /**
     * Records a system event into the database activity log
     */
    public static function log($conn, $userId, $userRole, $action, $module, $targetId, $description, $metaData = null)
    {
        $ipAddress = self::getIpAddress();
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
        
        // Convert array data to JSON string representation if provided
        $metaJson = $metaData ? json_encode($metaData) : null;

        $query = "INSERT INTO activity_logs 
                    (user_id, user_role, action, module, target_id, description, meta_data, ip_address, user_agent) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                  
        $stmt = $conn->prepare($query);
        $stmt->bind_param(
            "isssissss", 
            $userId, 
            $userRole, 
            $action, 
            $module, 
            $targetId, 
            $description, 
            $metaJson, 
            $ipAddress, 
            $userAgent
        );
        
        $status = $stmt->execute();
        $stmt->close();
        return $status;
    }

    /**
     * Safely reads client proxy IP maps
     */
    private static function getIpAddress() 
    {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        }
        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }
}