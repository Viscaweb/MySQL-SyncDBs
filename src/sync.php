<?php
/**
 * MySQL Database Synchronization Script
 * Dumps local databases and imports them to an external host
 */

class DatabaseSync {
    private $sourceHost;
    private $sourceUser;
    private $sourcePass;
    private $sourcePort;
    private $destHost;
    private $destUser;
    private $destPass;
    private $destPort;
    private $databases;
    private $logFile;

    public function __construct() {
        $this->loadEnvironmentVariables();
        $this->logFile = '/app/logs/sync.log';
        $this->ensureLogDirectory();
    }

    private function loadEnvironmentVariables() {
        // Source database configuration
        $this->sourceHost = getenv('SOURCE_HOST') ?: 'localhost';
        $this->sourceUser = getenv('SOURCE_USER') ?: 'root';
        $this->sourcePass = getenv('SOURCE_PASS');
        $this->sourcePort = getenv('SOURCE_PORT') ?: '3306';

        // Destination database configuration
        $this->destHost = getenv('DEST_HOST');
        $this->destUser = getenv('DEST_USER');
        $this->destPass = getenv('DEST_PASS');
        $this->destPort = getenv('DEST_PORT') ?: '3306';

        // Databases to sync
        $databasesJson = getenv('DATABASES');
        if (!$databasesJson) {
            throw new Exception('DATABASES environment variable is required');
        }

        $this->databases = json_decode($databasesJson, true);
        if (!is_array($this->databases)) {
            throw new Exception('DATABASES must be a valid JSON array');
        }

        // Validate required environment variables
        if (!$this->sourcePass || !$this->destHost || !$this->destUser || !$this->destPass) {
            throw new Exception('Missing required environment variables');
        }
    }

    private function ensureLogDirectory() {
        if (!is_dir('/app/logs')) {
            mkdir('/app/logs', 0755, true);
        }
    }

    private function log($message, $level = 'INFO') {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] [$level] $message" . PHP_EOL;
        file_put_contents($this->logFile, $logMessage, FILE_APPEND | LOCK_EX);
        echo $logMessage;
    }

    private function executeCommand($command, $description) {
        $this->log("Executing: $description");
        
        $output = [];
        $returnCode = 0;
        
        exec($command . ' 2>&1', $output, $returnCode);
        
        if ($returnCode !== 0) {
            $errorMessage = "Command failed: " . implode("\n", $output);
            $this->log($errorMessage, 'ERROR');
            throw new Exception($errorMessage);
        }
        
        $this->log("Successfully completed: $description");
        return $output;
    }

    private function testConnection($host, $user, $pass, $port, $type) {
        $this->log("Testing $type database connection...");
        
        $command = sprintf(
            'mysql -h%s -u%s -p%s -P%s --skip-ssl -e "SELECT 1;" 2>/dev/null',
            escapeshellarg($host),
            escapeshellarg($user),
            escapeshellarg($pass),
            escapeshellarg($port)
        );
        
        $output = [];
        $returnCode = 0;
        exec($command, $output, $returnCode);
        
        if ($returnCode !== 0) {
            throw new Exception("Cannot connect to $type database at $host:$port");
        }
        
        $this->log("Successfully connected to $type database");
    }

    private function dumpDatabase($database) {
        $dumpFile = "/tmp/{$database}_dump.sql";
        $this->log("Creating dump for database: $database");
        
        $command = sprintf(
            'mysqldump -h%s -u%s -p%s -P%s --skip-ssl --single-transaction %s > %s',
            escapeshellarg($this->sourceHost),
            escapeshellarg($this->sourceUser),
            escapeshellarg($this->sourcePass),
            escapeshellarg($this->sourcePort),
            escapeshellarg($database),
            escapeshellarg($dumpFile)
        );
        
        $this->executeCommand($command, "Dumping database $database");
        
        // Verify dump file was created and has content
        if (!file_exists($dumpFile) || filesize($dumpFile) === 0) {
            throw new Exception("Dump file for $database is empty or missing");
        }
        
        $this->log("Dump created successfully: " . filesize($dumpFile) . " bytes");
        return $dumpFile;
    }

    private function importDatabase($database, $dumpFile) {
        $this->log("Importing database: $database to destination");
        
        $command = sprintf(
            'mysql -h%s -u%s -p%s -P%s --skip-ssl %s < %s',
            escapeshellarg($this->destHost),
            escapeshellarg($this->destUser),
            escapeshellarg($this->destPass),
            escapeshellarg($this->destPort),
            escapeshellarg($database),
            escapeshellarg($dumpFile)
        );
        
        $this->executeCommand($command, "Importing database $database to destination");
        $this->log("Successfully imported database: $database");
    }

    private function cleanupDumpFile($dumpFile) {
        if (file_exists($dumpFile)) {
            unlink($dumpFile);
            $this->log("Cleaned up dump file: " . basename($dumpFile));
        }
    }

    public function sync() {
        $this->log("Starting database synchronization process");
        
        try {
            // Test connections before starting
            $this->testConnection($this->sourceHost, $this->sourceUser, $this->sourcePass, $this->sourcePort, 'source');
            $this->testConnection($this->destHost, $this->destUser, $this->destPass, $this->destPort, 'destination');
            
            $successCount = 0;
            $errorCount = 0;
            
            foreach ($this->databases as $database) {
                $dumpFile = null;
                
                try {
                    $this->log("Processing database: $database");
                    
                    // Create dump
                    $dumpFile = $this->dumpDatabase($database);
                    
                    // Import to destination
                    $this->importDatabase($database, $dumpFile);
                    
                    $successCount++;
                    $this->log("Successfully synchronized database: $database");
                    
                } catch (Exception $e) {
                    $errorCount++;
                    $this->log("Failed to synchronize database $database: " . $e->getMessage(), 'ERROR');
                } finally {
                    // Always cleanup dump file
                    if ($dumpFile) {
                        $this->cleanupDumpFile($dumpFile);
                    }
                }
            }
            
            $this->log("Synchronization completed. Success: $successCount, Errors: $errorCount");
            
            if ($errorCount > 0) {
                throw new Exception("Some databases failed to synchronize ($errorCount errors)");
            }
            
        } catch (Exception $e) {
            $this->log("Synchronization failed: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
}

// Main execution
try {
    $sync = new DatabaseSync();
    $sync->sync();
} catch (Exception $e) {
    echo "Fatal error: " . $e->getMessage() . PHP_EOL;
    exit(1);
}
