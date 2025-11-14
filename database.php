<?php
class Database {
    private $host = "localhost";
    private $db_name = "bond_event";
    private $username = "root";
    private $password = "";
    public $conn;

    // Database connection
    public function getConnection() {
        $this->conn = null;

        try {
            $this->conn = new PDO("mysql:host=" . $this->host . ";dbname=" . $this->db_name, $this->username, $this->password);
            $this->conn->exec("set names utf8");
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }

        return $this->conn;
    }

    // Install database tables
    public function installDatabase() {
        try {
            $conn = new PDO("mysql:host=" . $this->host, $this->username, $this->password);
            $conn->exec("CREATE DATABASE IF NOT EXISTS " . $this->db_name);
            $conn = null;

            // Now connect to the specific database
            $this->conn = $this->getConnection();

            // Users table
            $sql = "CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                email VARCHAR(100) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                phone VARCHAR(20),
                role ENUM('admin', 'user') DEFAULT 'user',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )";

            $this->conn->exec($sql);

            // Events table
            $sql = "CREATE TABLE IF NOT EXISTS events (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                description TEXT,
                event_type ENUM('corporate', 'birthday', 'concert', 'anniversary', 'party') NOT NULL,
                environment ENUM('indoor', 'outdoor', 'hybrid', 'destination') NOT NULL,
                venue VARCHAR(255),
                start_datetime DATETIME NOT NULL,
                end_datetime DATETIME NOT NULL,
                capacity INT,
                price DECIMAL(10,2),
                organizer_id INT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (organizer_id) REFERENCES users(id)
            )";

            $this->conn->exec($sql);

            // Event categories table
            $sql = "CREATE TABLE IF NOT EXISTS event_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                description TEXT
            )";

            $this->conn->exec($sql);

            // Bookings table
            $sql = "CREATE TABLE IF NOT EXISTS bookings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                event_id INT NOT NULL,
                user_id INT NOT NULL,
                booking_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                num_tickets INT NOT NULL,
                total_price DECIMAL(10,2) NOT NULL,
                status ENUM('pending', 'confirmed', 'cancelled') DEFAULT 'pending',
                payment_status ENUM('unpaid', 'paid', 'refunded') DEFAULT 'unpaid',
                FOREIGN KEY (event_id) REFERENCES events(id),
                FOREIGN KEY (user_id) REFERENCES users(id)
            )";

            $this->conn->exec($sql);

            // Services table
            $sql = "CREATE TABLE IF NOT EXISTS services (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                description TEXT,
                price DECIMAL(10,2),
                category VARCHAR(100)
            )";

            $this->conn->exec($sql);

            // Event services (many-to-many relationship)
            $sql = "CREATE TABLE IF NOT EXISTS event_services (
                event_id INT NOT NULL,
                service_id INT NOT NULL,
                quantity INT DEFAULT 1,
                PRIMARY KEY (event_id, service_id),
                FOREIGN KEY (event_id) REFERENCES events(id),
                FOREIGN KEY (service_id) REFERENCES services(id)
            )";

            $this->conn->exec($sql);

            // Gallery table
            $sql = "CREATE TABLE IF NOT EXISTS gallery (
                id INT AUTO_INCREMENT PRIMARY KEY,
                event_id INT,
                image_path VARCHAR(255) NOT NULL,
                caption VARCHAR(255),
                upload_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (event_id) REFERENCES events(id)
            )";

            $this->conn->exec($sql);

            // Insert initial event categories
            $this->initializeCategories();

            // Insert admin user if not exists
            $this->createAdminUser();

            return true;
        } catch(PDOException $exception) {
            echo "Database installation error: " . $exception->getMessage();
            return false;
        }
    }

    private function initializeCategories() {
        $categories = [
            ['name' => 'Corporate', 'description' => 'Product launches, conferences, seminars, team building'],
            ['name' => 'Birthday', 'description' => 'Kids, teen, adult, and milestone birthdays'],
            ['name' => 'Concert', 'description' => 'Local bands, national artists, international stars, music festivals'],
            ['name' => 'Anniversary', 'description' => 'Silver (25 years), Golden (50 years), Diamond (60 years), Work Anniversary'],
            ['name' => 'Parties', 'description' => 'Cocktail, themed, graduation, holiday parties']
        ];

        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM event_categories");
        $stmt->execute();
        $count = $stmt->fetchColumn();

        if ($count == 0) {
            $stmt = $this->conn->prepare("INSERT INTO event_categories (name, description) VALUES (:name, :description)");
            
            foreach ($categories as $category) {
                $stmt->bindParam(':name', $category['name']);
                $stmt->bindParam(':description', $category['description']);
                $stmt->execute();
            }
        }
    }

    private function createAdminUser() {
        $email = "admin@bondevent.com";
        $stmt = $this->conn->prepare("SELECT id FROM users WHERE email = :email");
        $stmt->bindParam(':email', $email);
        $stmt->execute();

        if ($stmt->rowCount() == 0) {
            $name = "Admin";
            $password = password_hash("admin123", PASSWORD_BCRYPT);
            $role = "admin";
            $phone = "9022002122";

            $stmt = $this->conn->prepare("INSERT INTO users (name, email, password, phone, role) VALUES (:name, :email, :password, :phone, :role)");
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':password', $password);
            $stmt->bindParam(':phone', $phone);
            $stmt->bindParam(':role', $role);
            $stmt->execute();
        }
    }

    // User CRUD operations
    public function createUser($name, $email, $password, $phone) {
        $query = "INSERT INTO users (name, email, password, phone) VALUES (:name, :email, :password, :phone)";
        $stmt = $this->conn->prepare($query);

        $password_hash = password_hash($password, PASSWORD_BCRYPT);

        $stmt->bindParam(':name', $name);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':password', $password_hash);
        $stmt->bindParam(':phone', $phone);

        return $stmt->execute();
    }

    public function getUserByEmail($email) {
        $query = "SELECT * FROM users WHERE email = :email";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Event CRUD operations
    public function createEvent($title, $description, $event_type, $environment, $venue, $start_datetime, $end_datetime, $capacity, $price, $organizer_id) {
        $query = "INSERT INTO events (title, description, event_type, environment, venue, start_datetime, end_datetime, capacity, price, organizer_id) 
                  VALUES (:title, :description, :event_type, :environment, :venue, :start_datetime, :end_datetime, :capacity, :price, :organizer_id)";
        
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(':title', $title);
        $stmt->bindParam(':description', $description);
        $stmt->bindParam(':event_type', $event_type);
        $stmt->bindParam(':environment', $environment);
        $stmt->bindParam(':venue', $venue);
        $stmt->bindParam(':start_datetime', $start_datetime);
        $stmt->bindParam(':end_datetime', $end_datetime);
        $stmt->bindParam(':capacity', $capacity);
        $stmt->bindParam(':price', $price);
        $stmt->bindParam(':organizer_id', $organizer_id);
        
        return $stmt->execute();
    }

    public function getEvents($type = null, $environment = null) {
        $query = "SELECT * FROM events WHERE 1=1";
        
        if ($type) {
            $query .= " AND event_type = :type";
        }
        
        if ($environment) {
            $query .= " AND environment = :environment";
        }
        
        $query .= " ORDER BY start_datetime ASC";
        
        $stmt = $this->conn->prepare($query);
        
        if ($type) {
            $stmt->bindParam(':type', $type);
        }
        
        if ($environment) {
            $stmt->bindParam(':environment', $environment);
        }
        
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Booking operations
    public function createBooking($event_id, $user_id, $num_tickets, $total_price) {
        $query = "INSERT INTO bookings (event_id, user_id, num_tickets, total_price) 
                  VALUES (:event_id, :user_id, :num_tickets, :total_price)";
        
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(':event_id', $event_id);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':num_tickets', $num_tickets);
        $stmt->bindParam(':total_price', $total_price);
        
        return $stmt->execute();
    }

    // Gallery operations
    public function addGalleryImage($event_id, $image_path, $caption = null) {
        $query = "INSERT INTO gallery (event_id, image_path, caption) VALUES (:event_id, :image_path, :caption)";
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(':event_id', $event_id);
        $stmt->bindParam(':image_path', $image_path);
        $stmt->bindParam(':caption', $caption);
        
        return $stmt->execute();
    }

    public function getGalleryImages($event_id = null) {
        $query = "SELECT * FROM gallery";
        
        if ($event_id) {
            $query .= " WHERE event_id = :event_id";
        }
        
        $query .= " ORDER BY upload_date DESC";
        
        $stmt = $this->conn->prepare($query);
        
        if ($event_id) {
            $stmt->bindParam(':event_id', $event_id);
        }
        
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>