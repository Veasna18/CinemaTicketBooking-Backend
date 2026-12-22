CREATE DATABASE IF NOT EXISTS CinemaTaket CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE CinemaTaket;

CREATE TABLE IF NOT EXISTS Movies (
    MovieID INT AUTO_INCREMENT PRIMARY KEY,
    Title VARCHAR(150) NOT NULL,
    Description TEXT NULL,
    Genre VARCHAR(80) NULL,
    DurationMinutes INT NOT NULL,
    Rating VARCHAR(20) NULL,
    PosterURL VARCHAR(500) NULL,
    BannerURL VARCHAR(500) NULL,
    ReleaseDate DATE NULL,
    Origin VARCHAR(30) NULL,
    IsActive TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS Halls (
    HallID INT AUTO_INCREMENT PRIMARY KEY,
    HallName VARCHAR(80) NOT NULL,
    TotalRows INT NOT NULL,
    SeatsPerRow INT NOT NULL
);

CREATE TABLE IF NOT EXISTS Seats (
    SeatID INT AUTO_INCREMENT PRIMARY KEY,
    HallID INT NOT NULL,
    RowLabel CHAR(1) NOT NULL,
    SeatNumber INT NOT NULL,
    SeatType VARCHAR(20) NOT NULL DEFAULT 'Standard',
    UNIQUE KEY UQ_Seat (HallID, RowLabel, SeatNumber),
    FOREIGN KEY (HallID) REFERENCES Halls(HallID)
);

CREATE TABLE IF NOT EXISTS Showtimes (
    ShowtimeID INT AUTO_INCREMENT PRIMARY KEY,
    MovieID INT NOT NULL,
    HallID INT NOT NULL,
    StartTime DATETIME NOT NULL,
    TicketPrice DECIMAL(10,2) NOT NULL,
    Status VARCHAR(20) NOT NULL DEFAULT 'Scheduled',
    UNIQUE KEY UQ_Showtime_Hall_Start (HallID, StartTime),
    INDEX IX_Showtimes_Movie_Start (MovieID, StartTime),
    INDEX IX_Showtimes_Status_Date (Status, StartTime),
    FOREIGN KEY (MovieID) REFERENCES Movies(MovieID),
    FOREIGN KEY (HallID) REFERENCES Halls(HallID)
);

CREATE TABLE IF NOT EXISTS Bookings (
    BookingID INT AUTO_INCREMENT PRIMARY KEY,
    BookingCode CHAR(36) NOT NULL,
    CustomerName VARCHAR(120) NOT NULL,
    CustomerEmail VARCHAR(254) NOT NULL,
    CustomerPhone VARCHAR(30) NULL,
    ShowtimeID INT NOT NULL,
    BookingDate DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    TotalAmount DECIMAL(10,2) NOT NULL,
    OriginalAmount DECIMAL(10,2) NULL,
    DiscountCode VARCHAR(40) NULL,
    DiscountAmount DECIMAL(10,2) NULL,
    Status VARCHAR(20) NOT NULL DEFAULT 'Confirmed',
    INDEX IX_Bookings_Date (BookingDate),
    FOREIGN KEY (ShowtimeID) REFERENCES Showtimes(ShowtimeID)
);

CREATE TABLE IF NOT EXISTS BookingSeats (
    BookingSeatID INT AUTO_INCREMENT PRIMARY KEY,
    BookingID INT NOT NULL,
    ShowtimeID INT NOT NULL,
    SeatID INT NOT NULL,
    TicketPrice DECIMAL(10,2) NOT NULL,
    UNIQUE KEY UQ_Booked_Seat (ShowtimeID, SeatID),
    INDEX IX_BookingSeats_Showtime (ShowtimeID, SeatID),
    FOREIGN KEY (BookingID) REFERENCES Bookings(BookingID),
    FOREIGN KEY (ShowtimeID) REFERENCES Showtimes(ShowtimeID),
    FOREIGN KEY (SeatID) REFERENCES Seats(SeatID)
);

CREATE TABLE IF NOT EXISTS Concessions (
    ConcessionID INT AUTO_INCREMENT PRIMARY KEY,
    Name VARCHAR(100) NOT NULL,
    Description VARCHAR(300) NULL,
    Price DECIMAL(10,2) NOT NULL,
    ImageURL VARCHAR(500) NULL,
    IsAvailable TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS BookingConcessions (
    BookingConcessionID INT AUTO_INCREMENT PRIMARY KEY,
    BookingID INT NOT NULL,
    ConcessionID INT NOT NULL,
    Quantity INT NOT NULL,
    UnitPrice DECIMAL(10,2) NOT NULL,
    CHECK (Quantity > 0),
    FOREIGN KEY (BookingID) REFERENCES Bookings(BookingID),
    FOREIGN KEY (ConcessionID) REFERENCES Concessions(ConcessionID)
);

CREATE TABLE IF NOT EXISTS AdminUsers (
    AdminID INT AUTO_INCREMENT PRIMARY KEY,
    Username VARCHAR(80) NOT NULL UNIQUE,
    PasswordHash VARCHAR(255) NOT NULL,
    DisplayName VARCHAR(120) NOT NULL,
    Role VARCHAR(20) NOT NULL DEFAULT 'Admin',
    IsActive TINYINT(1) NOT NULL DEFAULT 1,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS Discounts (
    DiscountID INT AUTO_INCREMENT PRIMARY KEY,
    Code VARCHAR(40) NOT NULL UNIQUE,
    Description VARCHAR(300) NULL,
    DiscountType VARCHAR(10) NOT NULL,
    DiscountValue DECIMAL(10,2) NOT NULL,
    StartDate DATETIME NOT NULL,
    EndDate DATETIME NOT NULL,
    UsageLimit INT NULL,
    UsedCount INT NOT NULL DEFAULT 0,
    IsActive TINYINT(1) NOT NULL DEFAULT 1,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS TeamMembers (
    TeamMemberID INT AUTO_INCREMENT PRIMARY KEY,
    Name VARCHAR(120) NOT NULL,
    Role VARCHAR(80) NOT NULL,
    Responsibility VARCHAR(300) NULL,
    ImageURL VARCHAR(500) NULL,
    FacebookURL VARCHAR(500) NULL,
    TelegramURL VARCHAR(500) NULL,
    GitHubURL VARCHAR(500) NULL,
    SortOrder INT NOT NULL DEFAULT 0,
    IsActive TINYINT(1) NOT NULL DEFAULT 1,
    CreatedAt DATETIME NULL
);
