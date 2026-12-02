# 🚗 Smart Parking Management System

A web-based Smart Parking Management System built using PHP and MySQL to simplify parking slot discovery, booking, and management.

## 🌐 Live Demo

**[Visit Smart Parking Website](https://smartparking.rf.gd/)**

## 📌 About the Project

Smart Parking is a web-based platform designed to make parking management easier and more convenient. Users can find nearby parking locations, check slot availability, book parking spaces, and manage their vehicles.

The system also provides an administration dashboard to manage parking locations, parking slots, bookings, and payments.

## ✨ Features

- User registration and login
- User dashboard
- Nearby parking location search
- Current location detection
- Parking slot availability
- Parking slot booking
- Vehicle management
- Booking history
- Payment management
- Admin dashboard
- Parking location and slot management
- SmartPark AI assistant
- OpenStreetMap integration

## 🛠️ Technologies Used

| Technology | Purpose |
|---|---|
| PHP | Backend development |
| MySQL | Database management |
| HTML5 | Website structure |
| CSS3 | Styling and design |
| JavaScript | Interactive functionality |
| OpenStreetMap | Map and location services |
| Gemini API | AI assistant (optional) |

## 📂 Project Structure

```text
Smart-Parking-System/
│
├── admin/
├── api/
├── assets/
├── config/
├── css/
├── js/
├── partials/
│
├── index.php
├── login.php
├── register.php
├── dashboard.php
├── find-parking.php
├── book-slot.php
├── my-bookings.php
├── my-vehicles.php
├── parking-history.php
├── payments.php
│
├── admin-dashboard.php
├── database.sql
└── README.md
```

## ⚙️ Installation (Local Setup)

1. Install XAMPP.
2. Clone or download this repository.
3. Move the project folder into `C:\xampp\htdocs`.
4. Start Apache and MySQL from XAMPP.
5. Open phpMyAdmin.
6. Create a database named `smart_parking`.
7. Import the `database.sql` file.
8. Configure your database credentials in `config/database.php`.
9. Open the website:

```text
http://localhost/Smart-Parking-System/
```

## 🗺️ Location Services

The project uses OpenStreetMap-based services for location search and nearby place discovery. Google Maps API configuration is optional.

## 🤖 SmartPark AI

The project includes a SmartPark AI assistant with a local fallback. Gemini API configuration is optional.

## 🚀 Deployment

The live website is hosted on InfinityFree using PHP and MySQL.

**Live Website:** https://smartparking.rf.gd/

## 👨‍💻 Developer

**Jay Zingre**

GitHub: [@jayzingre](https://github.com/jayzingre)

---

⭐ If you find this project interesting, consider giving the repository a star!


---

## 📸 Project Screenshots

### 1. Home Page
![Smart Parking Home Page](screenshots/01-home-page.png)

### 2. Registration Page
![Registration Page](screenshots/02-registration-page.png)

### 3. User Dashboard
![User Dashboard](screenshots/03-user-dashboard.png)

### 4. Find Parking
![Find Parking](screenshots/04-find-parking.png)

### 5. Book a Slot
![Book a Slot](screenshots/05-book-a-slot.png)

### 6. Payment Page
![Payment Page](screenshots/06-payment-page.png)

### 7. Select Parking Slot
![Select Parking Slot](screenshots/07-select-parking-slot.png)

### 8. Sidebar Menu
![Sidebar Menu](screenshots/08-sidebar-menu.png)
