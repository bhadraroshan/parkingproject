<?php
session_start();
require 'db.php';

// Get available parking slots
$slots = [];
$query = "SELECT * FROM parking_slots WHERE status = 'Available' ORDER BY floor, slot_number";
$result = mysqli_query($conn, $query);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $slots[] = $row;
    }
}

// Get user's active booking if logged in
$active_booking = null;
if (isset($_SESSION['user_id'])) {
    $stmt = mysqli_prepare($conn, "SELECT b.*, p.slot_number 
                                    FROM bookings b 
                                    JOIN parking_slots p ON b.slot_id = p.id 
                                    WHERE b.user_id = ? AND b.status = 'Active' 
                                    ORDER BY b.created_at DESC 
                                    LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $active_booking = mysqli_fetch_assoc($result);
}

function getParkingArea($slot) {
    $location = $slot['location_name'] ?? $slot['address'] ?? '';
    if (stripos($location, 'Samakhusi') !== false) return 'samakhusi';
    if (stripos($location, 'Buddhanilkantha') !== false) return 'buddhanilkantha';
    return 'other';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>goPark · Find & Book Parking</title>
    <!-- Google Font & Font Awesome 6 -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* ---------- GLOBAL / RESET ---------- */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #ffffff;
            color: #0b2b3c;
            line-height: 1.5;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* ---------- GOPARK NAVBAR – clean, white ---------- */
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 5%;
            background: white;
            box-shadow: 0 2px 20px rgba(0,20,40,0.04);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 800;
            font-size: 1.7rem;
            color: #0369a1;
        }

        .nav-brand i {
            color: #0284c7;
            font-size: 1.9rem;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 1.8rem;
        }

        .nav-links a {
            text-decoration: none;
            color: #1e4a6b;
            font-weight: 600;
            font-size: 0.95rem;
            transition: 0.2s;
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }

        .nav-links a:hover {
            color: #0284c7;
        }

        .nav-links .btn-nav {
            background: #0284c7;
            color: white;
            padding: 0.6rem 1.6rem;
            border-radius: 60px;
            font-weight: 700;
            box-shadow: 0 8px 16px rgba(2,132,199,0.2);
        }

        .nav-links .btn-nav:hover {
            background: #0369a1;
            color: white;
        }

        .user-span {
            background: #e6f3ff;
            color: #0369a1;
            padding: 0.4rem 1.2rem;
            border-radius: 40px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        /* ---------- ACTIVE BOOKING BANNER (unchanged, adapted) ---------- */
        .active-booking {
            background: linear-gradient(95deg, #f0f9ff, #e6f2fd);
            border-left: 10px solid #0284c7;
            border-radius: 0 24px 24px 0;
            margin: 1.8rem 5%;
            padding: 1.2rem 2rem;
            display: flex;
            align-items: center;
            gap: 1.2rem;
            color: #0369a1;
            font-weight: 600;
            box-shadow: 0 12px 28px rgba(2,132,199,0.12);
            backdrop-filter: blur(4px);
        }

        .active-booking i {
            font-size: 2rem;
            color: #0284c7;
        }

        .active-booking a {
            color: #0369a1;
            font-weight: 700;
            text-decoration: underline;
            text-underline-offset: 4px;
            transition: 0.2s;
        }

        /* ---------- GOPARK HERO – "Parking made easy" ---------- */
        .gopark-hero {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 3rem;
            padding: 3rem 5% 2rem;
            flex-wrap: wrap;
        }

        .hero-content {
            flex: 1 1 380px;
        }

        .hero-content h2 {
            font-size: 1.2rem;
            font-weight: 600;
            color: #0284c7;
            text-transform: uppercase;
            letter-spacing: 2px;
            margin-bottom: 0.8rem;
        }

        .hero-content h1 {
            font-size: 3.2rem;
            font-weight: 800;
            color: #0c4a6e;
            line-height: 1.2;
            margin-bottom: 1.2rem;
        }

        .hero-content p {
            font-size: 1.2rem;
            color: #1e4a6b;
            max-width: 550px;
            margin-bottom: 2rem;
        }

        .hero-buttons {
            display: flex;
            gap: 1.2rem;
            flex-wrap: wrap;
        }

        .btn-primary {
            background: #0284c7;
            color: white;
            padding: 0.9rem 2.2rem;
            border-radius: 60px;
            font-weight: 700;
            font-size: 1rem;
            border: none;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            box-shadow: 0 12px 24px rgba(2,132,199,0.25);
        }

        .btn-primary:hover {
            background: #0369a1;
            transform: translateY(-2px);
            box-shadow: 0 18px 30px rgba(2,132,199,0.3);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid #0284c7;
            color: #0284c7;
            padding: 0.9rem 2.2rem;
            border-radius: 60px;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
        }

        .btn-outline:hover {
            background: #f0f9ff;
            border-color: #0369a1;
            color: #0369a1;
        }

        .hero-badge {
            margin-top: 2rem;
            background: rgba(2,132,199,0.1);
            padding: 0.5rem 1.5rem;
            border-radius: 60px;
            color: #0369a1;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .hero-image {
            flex: 1 1 300px;
            display: flex;
            justify-content: center;
        }

        .hero-image img {
            width: 100%;
            max-width: 480px;
            border-radius: 32px;
            box-shadow: 0 30px 45px -12px rgba(2,132,199,0.2);
        }

        /* ---------- HOW IT WORKS – simple 2 steps ---------- */
        .how-it-works {
            background: #f8fcff;
            padding: 4rem 5%;
            margin: 2rem 0;
            border-radius: 60px 60px 0 0;
        }

        .section-title {
            font-size: 2.2rem;
            font-weight: 700;
            color: #0c4a6e;
            text-align: center;
            margin-bottom: 1rem;
        }

        .section-sub {
            text-align: center;
            color: #1e4a6b;
            font-size: 1.2rem;
            max-width: 700px;
            margin: 0 auto 3rem;
        }

        .steps-grid {
            display: flex;
            justify-content: center;
            gap: 3rem;
            flex-wrap: wrap;
        }

        .step-item {
            background: white;
            border-radius: 32px;
            padding: 2rem 2rem;
            flex: 1 1 260px;
            box-shadow: 0 15px 30px rgba(0,0,0,0.02);
            border: 1px solid #e2f0ff;
            text-align: center;
        }

        .step-icon {
            background: #e0f2fe;
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
            color: #0284c7;
            font-size: 1.8rem;
        }

        .step-item h3 {
            font-size: 1.6rem;
            font-weight: 700;
            color: #0369a1;
            margin-bottom: 0.5rem;
        }

        .step-item p {
            color: #1e4a6b;
            font-weight: 500;
        }

        /* ---------- EV DRIVERS SECTION ---------- */
        .ev-section {
            display: flex;
            align-items: center;
            gap: 3rem;
            padding: 3rem 5%;
            flex-wrap: wrap;
            background: white;
        }

        .ev-content {
            flex: 1 1 350px;
        }

        .ev-badge {
            background: #dcfce7;
            color: #15803d;
            padding: 0.3rem 1.2rem;
            border-radius: 60px;
            font-weight: 700;
            font-size: 0.9rem;
            display: inline-block;
            margin-bottom: 1rem;
        }

        .ev-content h2 {
            font-size: 2.2rem;
            font-weight: 700;
            color: #0c4a6e;
            margin-bottom: 1.2rem;
        }

        .ev-content p {
            color: #1e4a6b;
            font-size: 1.1rem;
            margin-bottom: 1.8rem;
        }

        .ev-list {
            list-style: none;
            margin-bottom: 2rem;
        }

        .ev-list li {
            display: flex;
            gap: 0.8rem;
            align-items: baseline;
            margin-bottom: 0.9rem;
            color: #164863;
            font-weight: 500;
        }

        .ev-list i {
            color: #0284c7;
            width: 20px;
        }

        .power-badge {
            background: linear-gradient(145deg, #facc15, #eab308);
            color: #0c0a2a;
            padding: 0.7rem 1.8rem;
            border-radius: 60px;
            font-weight: 800;
            font-size: 1.3rem;
            display: inline-flex;
            align-items: center;
            gap: 0.7rem;
            box-shadow: 0 12px 24px rgba(250,204,21,0.25);
        }

        .ev-image {
            flex: 1 1 300px;
            display: flex;
            justify-content: center;
        }

        .ev-image img {
            max-width: 100%;
            border-radius: 32px;
            box-shadow: 0 25px 40px -12px #0284c733;
        }

        /* ---------- GOPARK ADVANTAGE – 6 cards with icons ---------- */
        .advantage-section {
            background: #f1f9ff;
            padding: 4rem 5%;
            border-radius: 60px 60px 0 0;
        }

        .advantage-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-top: 2.5rem;
        }

        .advantage-card {
            background: white;
            border-radius: 24px;
            padding: 2rem 1.8rem;
            box-shadow: 0 12px 30px rgba(0,0,0,0.02);
            border: 1px solid #e6f2fd;
            transition: 0.2s;
        }

        .advantage-card:hover {
            transform: translateY(-6px);
            border-color: #7dd3fc;
            box-shadow: 0 24px 40px rgba(2,132,199,0.08);
        }

        .advantage-icon {
            background: #e6f3ff;
            width: 60px;
            height: 60px;
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #0284c7;
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
        }

        .advantage-card p {
            color: #1e4a6b;
            font-weight: 500;
            font-size: 1.05rem;
            line-height: 1.6;
        }

        /* ---------- MAP SECTION (unchanged from your design) ---------- */
        .map-location-section {
            background: white;
            border-radius: 32px;
            margin: 2rem 5%;
            padding: 1.8rem 2rem;
            box-shadow: 0 20px 35px rgba(2,132,199,0.08);
            border: 1px solid rgba(2,132,199,0.12);
        }

        .map-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 1.5rem;
        }

        .map-header h2 {
            font-size: 1.6rem;
            font-weight: 700;
            color: #0369a1;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        .destination-input-group {
            display: flex;
            align-items: center;
            background: #f1f5f9;
            border-radius: 50px;
            padding: 0.3rem 0.3rem 0.3rem 1.2rem;
            border: 1px solid #cbd5e1;
        }

        .destination-input-group input {
            border: none;
            background: transparent;
            padding: 0.6rem 0.2rem;
            font-size: 0.95rem;
            width: 220px;
            outline: none;
            font-weight: 500;
        }

        .destination-input-group button {
            background: #0284c7;
            border: none;
            color: white;
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            cursor: pointer;
        }

        .map-two-columns {
            display: flex;
            gap: 2rem;
            flex-wrap: wrap;
        }

        .map-container {
            flex: 2 1 400px;
            border-radius: 24px;
            overflow: hidden;
            height: 300px;
            border: 1px solid #e2e8f0;
        }

        .map-container iframe {
            width: 100%;
            height: 100%;
            border: 0;
        }

        .nearby-list {
            flex: 1 1 240px;
            background: #f8fcff;
            border-radius: 24px;
            padding: 1.2rem;
            border: 1px solid #cfe8ff;
        }

        .nearby-header {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 700;
            color: #0369a1;
            margin-bottom: 1.2rem;
            border-bottom: 2px solid #cfe8ff;
            padding-bottom: 0.7rem;
        }

        .nearby-items {
            display: flex;
            flex-direction: column;
            gap: 0.8rem;
        }

        .nearby-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0.8rem;
            background: white;
            border-radius: 16px;
            transition: 0.15s;
        }

        .nearby-item:hover {
            background: #e6f3ff;
            border-color: #7dd3fc;
            transform: translateX(5px);
        }

        .nearby-name i {
            color: #0284c7;
            width: 16px;
        }

        .nearby-dist {
            background: #e0f2fe;
            padding: 0.2rem 0.7rem;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 700;
            color: #0369a1;
        }

        /* ---------- FILTER & SORT BAR (unchanged) ---------- */
        .filter-bar {
            background: rgba(255,255,255,0.9);
            backdrop-filter: blur(12px);
            border-radius: 48px;
            margin: 2rem 5% 1rem;
            padding: 1.5rem 2rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1.5rem;
            box-shadow: 0 12px 40px rgba(0,0,0,0.04);
            border: 1px solid rgba(255,255,255,0.8);
        }

        .filter-group { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; }
        .filter-chip { background: white; border: 1px solid #cbd5e1; color: #1e293b; padding: 0.5rem 1.4rem; border-radius: 40px; font-size: 0.9rem; font-weight: 600; display: flex; align-items: center; gap: 0.5rem; cursor: pointer; transition: 0.15s; }
        .filter-chip.active { background: #0284c7; color: white; border-color: #0284c7; box-shadow: 0 8px 18px rgba(2,132,199,0.25); }
        .filter-chip.active i { color: white; }
        .filter-select, .sort-select { padding: 0.5rem 1.8rem 0.5rem 1.2rem; border-radius: 40px; border: 1px solid #cbd5e1; background: white; font-weight: 500; color: #0c4a6e; cursor: pointer; appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%230287c7' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 1rem center; background-size: 14px; }
        .search-box { display: flex; align-items: center; background: white; border-radius: 40px; padding: 0.25rem 0.25rem 0.25rem 1rem; border: 1px solid #cbd5e1; }
        .search-box input { border: none; padding: 0.5rem 0.2rem; font-size: 0.95rem; width: 160px; outline: none; background: transparent; }
        .search-box button { background: #0284c7; border: none; color: white; padding: 0.5rem 1.2rem; border-radius: 40px; font-weight: 600; cursor: pointer; }
        .price-slider-container { display: flex; align-items: center; gap: 1rem; background: white; padding: 0.3rem 1.2rem; border-radius: 40px; border: 1px solid #cbd5e1; }
        .price-slider-container span { font-weight: 600; color: #0284c7; }
        input[type=range] { width: 140px; height: 6px; -webkit-appearance: none; background: #e2e8f0; border-radius: 10px; outline: none; }
        input[type=range]::-webkit-slider-thumb { -webkit-appearance: none; width: 18px; height: 18px; background: #0284c7; border-radius: 50%; cursor: pointer; box-shadow: 0 4px 8px rgba(2,132,199,0.3); border: 2px solid white; }
        .clear-filters { background: transparent; border: 1px solid #94a3b8; color: #475569; padding: 0.5rem 1.5rem; border-radius: 40px; font-weight: 600; cursor: pointer; }
        .result-count { font-size: 0.9rem; font-weight: 600; color: #0284c7; background: #e0f2fe; padding: 0.3rem 1rem; border-radius: 40px; }

        /* ---------- PARKING SLOTS GRID (unchanged) ---------- */
        .parking-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 2rem;
            padding: 2rem 5%;
        }
        .slot-card { background: white; border-radius: 32px; padding: 1.8rem 1.5rem; box-shadow: 0 25px 40px -16px rgba(2,132,199,0.12); transition: 0.3s; display: flex; flex-direction: column; border-top: 8px solid; border-left: 1px solid rgba(255,255,255,0.6); border-right: 1px solid rgba(255,255,255,0.6); border-bottom: 1px solid rgba(255,255,255,0.6); }
        .slot-card.fade-out { opacity: 0.4; transform: scale(0.98); pointer-events: none; }
        .slot-card:hover { transform: translateY(-10px); box-shadow: 0 35px 55px -16px rgba(2,132,199,0.2); }
        .slot-number { font-size: 2.2rem; font-weight: 800; color: #075985; display: flex; justify-content: space-between; align-items: center; }
        .slot-type-icon { font-size: 2rem; }
        .location-name { font-weight: 700; color: #0f2b4d; font-size: 1.1rem; display: flex; align-items: center; gap: 0.5rem; }
        .address { font-size: 0.8rem; color: #475569; display: flex; align-items: baseline; gap: 0.3rem; }
        .slot-details { display: flex; flex-wrap: wrap; gap: 0.8rem 1.5rem; margin: 0.75rem 0; color: #1e4a6b; background: #fafdff; padding: 0.8rem 1.2rem; border-radius: 24px; border: 1px solid #cfe8ff; }
        .slot-details i { width: 1.3rem; color: #0284c7; }
        .slot-rate { font-size: 1.9rem; font-weight: 800; color: #0369a1; }
        .slot-rate small { font-size: 1rem; font-weight: 500; color: #5588a1; }
        .amenities-badges { display: flex; flex-wrap: wrap; gap: 0.4rem; margin: 0.5rem 0; }
        .amenity-badge { background: #e6f3ff; padding: 0.25rem 0.8rem; border-radius: 50px; font-size: 0.7rem; font-weight: 600; color: #0369a1; display: inline-flex; align-items: center; gap: 0.3rem; }
        .distance-badge { font-size: 0.75rem; color: #4b5563; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.3rem; }
        .status-badge { display: inline-flex; align-items: center; gap: 0.5rem; background: #22c55e; color: white; padding: 0.5rem 1.4rem; border-radius: 50px; font-weight: 700; font-size: 0.9rem; width: fit-content; margin: 0.6rem 0 1rem; }
        .book-btn { background: linear-gradient(145deg, #2563eb, #1e40af); color: white; border: none; padding: 1rem 1.8rem; border-radius: 50px; font-weight: 700; display: flex; align-items: center; justify-content: center; gap: 0.7rem; cursor: pointer; transition: 0.2s; margin-top: 0.6rem; }
        .book-btn:hover { background: #3b82f6; transform: scale(1.02); }

        /* ---------- FOR PROPERTY OWNERS – partner dashboard ---------- */
        .property-owners {
            background: linear-gradient(145deg, #0b2e4e, #0a3a4e);
            color: white;
            padding: 4rem 5%;
            margin-top: 3rem;
            border-radius: 60px 60px 0 0;
        }

        .owners-grid {
            display: flex;
            gap: 3rem;
            flex-wrap: wrap;
            align-items: center;
        }

        .owners-content {
            flex: 1 1 350px;
        }

        .owners-content h2 {
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 1.2rem;
            color: white;
        }

        .owners-content h2 span {
            color: #facc15;
        }

        .owners-content p {
            color: #cbd5e1;
            font-size: 1.1rem;
            margin-bottom: 2rem;
            max-width: 500px;
        }

        .partner-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-item {
            background: rgba(255,255,255,0.08);
            border-radius: 24px;
            padding: 1.2rem;
            backdrop-filter: blur(4px);
        }

        .stat-label {
            font-size: 0.8rem;
            text-transform: uppercase;
            color: #a5f3fc;
            letter-spacing: 1px;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            color: white;
        }

        .stat-change {
            color: #86efac;
            font-size: 0.8rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.2rem;
        }

        .owners-features {
            list-style: none;
            margin: 2rem 0;
        }

        .owners-features li {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            margin-bottom: 1rem;
            color: #e2f3ff;
            font-weight: 500;
        }

        .owners-features i {
            color: #facc15;
            width: 24px;
        }

        .btn-owners {
            background: #facc15;
            color: #0b2e4e;
            padding: 0.9rem 2.2rem;
            border-radius: 60px;
            font-weight: 800;
            border: none;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            box-shadow: 0 12px 24px rgba(250,204,21,0.3);
        }

        .btn-owners:hover {
            background: #eab308;
            transform: translateY(-2px);
        }

        .owners-image {
            flex: 1 1 300px;
            display: flex;
            justify-content: center;
        }

        .owners-image img {
            max-width: 100%;
            border-radius: 32px;
            box-shadow: 0 30px 50px rgba(0,0,0,0.4);
        }

        /* ---------- GOPARK FOOTER ---------- */
        .gopark-footer {
            background: #0c1e2e;
            color: #e2f3ff;
            padding: 3rem 5% 2rem;
            border-radius: 48px 48px 0 0;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 2.5rem;
            margin-bottom: 2.5rem;
        }

        .footer-col h4 {
            color: white;
            font-size: 1.1rem;
            margin-bottom: 1.2rem;
            font-weight: 700;
        }

        .footer-col a {
            display: block;
            color: #b8e1ff;
            text-decoration: none;
            margin-bottom: 0.7rem;
            font-weight: 500;
            transition: 0.2s;
        }

        .footer-col a:hover {
            color: white;
            text-decoration: underline;
        }

        .footer-bottom {
            text-align: center;
            padding-top: 2rem;
            border-top: 1px solid rgba(255,255,255,0.1);
            color: #9ac9e3;
        }

        /* ---------- RESPONSIVE ---------- */
        @media (max-width: 900px) {
            .nav-links { gap: 1rem; }
            .filter-bar { flex-direction: column; }
            .map-two-columns { flex-direction: column; }
            .ev-section { flex-direction: column; }
            .owners-grid { flex-direction: column; }
        }
        @media (max-width: 640px) {
            .navbar { flex-direction: column; gap: 1rem; }
            .nav-links { flex-wrap: wrap; justify-content: center; }
            .hero-content h1 { font-size: 2.4rem; }
        }
    </style>
</head>
<body>

    <!-- ========== GOPARK NAVIGATION ========== -->
    <nav class="navbar">
        <div class="nav-brand">
            <i class="fas fa-parking"></i>
            <span>Park EAse</span>
        </div>
        <div class="nav-links">
            <a href="#"><i class="fas fa-book"></i> BookParking</a>
            <a href="#"><i class="fas fa-compass"></i> HowItWorks</a>
            <a href="#"><i class="fas fa-bolt"></i> EV Charging</a>
            <a href="#"><i class="fas fa-building"></i> For Owners</a>
            <a href="#"><i class="fas fa-question-circle"></i> FAQ</a>
            <a href="#"><i class="fas fa-phone-alt"></i> Contact Us</a>

            <?php if (isset($_SESSION['user_id'])): ?>
                <?php if ($_SESSION['user_role'] === 'admin'): ?>
                    <a href="admin.php"><i class="fas fa-cog"></i> Admin</a>
                <?php endif; ?>
                <span class="user-span"><i class="fas fa-user-circle"></i> <?= htmlspecialchars($_SESSION['user_name']) ?></span>
                <a href="logout.php" class="btn-nav"><i class="fas fa-sign-out-alt"></i> Logout</a>
            <?php else: ?>
                <a href="login.php"><i class="fas fa-lock"></i> Login</a>
                <a href="register.php" class="btn-nav"><i class="fas fa-user-plus"></i> Register</a>
            <?php endif; ?>
            <a href="book.php" class="btn-nav" style="background: #0284c7; color: white;"><i class="fas fa-calendar-check"></i> Book Parking</a>
        </div>
    </nav>

    <!-- ========== ACTIVE BOOKING BANNER (if any) ========== -->
    <?php if ($active_booking): ?>
    <div class="active-booking">
        <i class="fas fa-circle-check"></i>
        <div>
            ✅ You have an active booking: <strong>Slot <?= $active_booking['slot_number'] ?></strong> 
            | Time: <?= date('h:i A', strtotime($active_booking['start_time'])) ?>
            <a href="mybookings.php">View Details <i class="fas fa-arrow-right"></i></a>
        </div>
    </div>
    <?php endif; ?>

    <!-- ========== GOPARK HERO – "Parking made easy" ========== -->
    <div class="gopark-hero">
        <div class="hero-content">
            <h2>Parking made easy</h2>
            <h1>Find Parking. <br>Anytime. Anywhere.</h1>
            <p>Book verified parking spaces and EV charging slots in seconds with goPark. Never circle the block again.</p>
            <div class="hero-buttons">
                <a href="book.php" class="btn-primary"><i class="fas fa-calendar-check"></i> Book Parking Now</a>
                <a href="#for-owners" class="btn-outline"><i class="fas fa-building"></i> For Parking Owners</a>
            </div>
            <div class="hero-badge">
                <i class="fas fa-check-circle"></i> <?= count($slots) ?>+ slots available now
            </div>
        </div>
        <div class="hero-image">
            <img src="https://images.unsplash.com/photo-1506521781263-d8422e82f27a?auto=format&fit=crop&w=800&q=80" alt="Parking made easy">
        </div>
    </div>

    <!-- ========== HOW IT WORKS ========== -->
    <div class="how-it-works">
        <h2 class="section-title">Finding and booking parking has never been easier.</h2>
        <p class="section-sub">Follow these simple steps.</p>
        <div class="steps-grid">
            <div class="step-item">
                <div class="step-icon"><i class="fas fa-magnifying-glass"></i></div>
                <h3>1. Find</h3>
                <p>Real‑time availability of parking or EV stations near your destination.</p>
            </div>
            <div class="step-item">
                <div class="step-icon"><i class="fas fa-circle-check"></i></div>
                <h3>2. Secure</h3>
                <p>Secure your spot in seconds. Instant confirmations. No surprises.</p>
            </div>
        </div>
    </div>

    <!-- ========== FOR EV DRIVERS ========== -->
    <div class="ev-section">
        <div class="ev-content">
            <span class="ev-badge"><i class="fas fa-bolt"></i> For EV Drivers</span>
            <h2>Covered</h2>
            <p>GoPark makes finding and reserving EV charging stations as easy as parking. No more range anxiety or waiting for chargers.</p>
            <ul class="ev-list">
                <li><i class="fas fa-battery-three-quarters"></i> Real-time charger availability and power levels</li>
                <li><i class="fas fa-location-dot"></i> Reserve a charging-enabled spot before you arrive</li>
                <li><i class="fas fa-plug"></i> Filter by connector type (Tesla, CCS, CHAdeMO)</li>
                <li><i class="fas fa-credit-card"></i> Integrated payment for both parking and charging</li>
                <li><i class="fas fa-bell"></i> Notifications when your vehicle is fully charged</li>
            </ul>
            <div class="power-badge">
                <i class="fas fa-bolt"></i> 50 kW Available
            </div>
        </div>
        <div class="ev-image">
            <img src="https://images.unsplash.com/photo-1593941707882-a5bba14938c7?auto=format&fit=crop&w=800&q=80" alt="EV Charging">
        </div>
    </div>

    <!-- ========== THE GOPARK ADVANTAGE ========== -->
    <div class="advantage-section">
        <h2 class="section-title">The GoPark Advantage</h2>
        <p class="section-sub">Designed to make parking and EV charging simple, reliable, and stress‑free.</p>
        <div class="advantage-grid">
            <div class="advantage-card">
                <div class="advantage-icon"><i class="fas fa-eye"></i></div>
                <p><strong>See up‑to‑date parking space availability.</strong> No more guessing or wasted time.</p>
            </div>
            <div class="advantage-card">
                <div class="advantage-icon"><i class="fas fa-shield"></i></div>
                <p><strong>Every parking location is verified</strong> for security and accuracy.</p>
            </div>
            <div class="advantage-card">
                <div class="advantage-icon"><i class="fas fa-credit-card"></i></div>
                <p><strong>Pay securely through the app.</strong> No need for cash or parking meters.</p>
            </div>
            <div class="advantage-card">
                <div class="advantage-icon"><i class="fas fa-headset"></i></div>
                <p><strong>Got a problem?</strong> Our support team is available around the clock.</p>
            </div>
            <div class="advantage-card">
                <div class="advantage-icon"><i class="fas fa-xmark"></i></div>
                <p><strong>Plans change.</strong> Cancel your booking with just a few taps.</p>
            </div>
            <div class="advantage-card">
                <div class="advantage-icon"><i class="fas fa-map"></i></div>
                <p><strong>Works seamlessly with Google Maps & Apple Maps</strong> for easy navigation.</p>
            </div>
        </div>
    </div>

    <!-- ========== MAP SECTION – Gongabu Bus Stop (unchanged) ========== -->
    <div class="map-location-section">
        <div class="map-header">
            <h2><i class="fas fa-map-location-dot"></i> Hourly Parking</h2>
            <div class="destination-input-group">
                <i class="fas fa-location-dot"></i>
                <input type="text" id="destinationInput" placeholder="Enter your destination" value="Gongabu Bus Stop">
                <button id="updateMapBtn"><i class="fas fa-arrow-right"></i></button>
            </div>
        </div>
        <div class="map-two-columns">
            <div class="map-container">
                <iframe 
                    src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3532.225123456789!2d85.3145644!3d27.7348846!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x39eb19274eae44b3%3A0xf73582111fa9828c!2sGongabu%20Bus%20Stop!5e0!3m2!1sen!2snp!4v1700000000000!5m2!1sen!2snp" 
                    allowfullscreen="" loading="lazy" title="Gongabu Bus Stop Map">
                </iframe>
            </div>
            <div class="nearby-list">
                <div class="nearby-header"><i class="fas fa-store-alt"></i> <span>Nearby</span></div>
                <div class="nearby-items">
                    <div class="nearby-item"><span class="nearby-name"><i class="fas fa-building"></i> Samakhusi Chowk</span><span class="nearby-dist">0.3 km</span></div>
                    <div class="nearby-item"><span class="nearby-name"><i class="fas fa-bus"></i> Gongabu Bus Stop</span><span class="nearby-dist">0.0 km</span></div>
                    <div class="nearby-item"><span class="nearby-name"><i class="fas fa-hospital"></i> HAMS Hospital</span><span class="nearby-dist">1.2 km</span></div>
                    <div class="nearby-item"><span class="nearby-name"><i class="fas fa-school"></i> Samakhusi School</span><span class="nearby-dist">0.7 km</span></div>
                    <div class="nearby-item"><span class="nearby-name"><i class="fas fa-shopping-cart"></i> Big Mart</span><span class="nearby-dist">1.5 km</span></div>
                    <div class="nearby-item"><span class="nearby-name"><i class="fas fa-parking"></i> Samakhusi Parking</span><span class="nearby-dist">0.1 km</span></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========== INTERACTIVE FILTER & SORT BAR (unchanged) ========== -->
    <div class="filter-bar">
        <div class="filter-group">
            <div class="filter-chip active" data-filter="type" data-value="all"><i class="fas fa-globe"></i> All</div>
            <div class="filter-chip" data-filter="type" data-value="Standard"><i class="fas fa-car"></i> Standard</div>
            <div class="filter-chip" data-filter="type" data-value="EV"><i class="fas fa-bolt"></i> EV</div>
            <div class="filter-chip" data-filter="type" data-value="Handicap"><i class="fas fa-wheelchair"></i> Handicap</div>
            <div class="filter-chip" data-filter="type" data-value="Premium"><i class="fas fa-star"></i> Premium</div>
        </div>
        <div class="filter-group">
            <select id="areaFilter" class="filter-select">
                <option value="all">📍 All areas</option>
                <option value="samakhusi">🏙️ Samakhusi</option>
                <option value="buddhanilkantha">🏞️ Buddhanilkantha</option>
            </select>
            <select id="floorFilter" class="filter-select">
                <option value="all">🏢 All floors</option>
                <option value="G">Ground</option>
                <option value="B1">Basement 1</option>
                <option value="1">1st Floor</option>
                <option value="2">2nd Floor</option>
                <option value="3">3rd Floor</option>
            </select>
            <select id="zoneFilter" class="filter-select">
                <option value="all">📍 All zones</option>
                <option value="A">Zone A</option>
                <option value="B">Zone B</option>
                <option value="C">Zone C</option>
                <option value="D">Zone D</option>
            </select>
        </div>
        <div class="price-slider-container">
            <i class="fas fa-tag" style="color:#0284c7;"></i>
            <span id="priceValue">NRP 80</span>
            <input type="range" id="priceSlider" min="0" max="200" value="200" step="5">
        </div>
        <div class="search-box">
            <input type="text" id="slotSearch" placeholder="🔍 Slot number (e.g. FF-01)">
            <button id="searchBtn">Search</button>
        </div>
        <select id="sortSelect" class="sort-select">
            <option value="default">📊 Sort by</option>
            <option value="price-asc">💰 Price: Low to High</option>
            <option value="price-desc">💰 Price: High to Low</option>
            <option value="slot-asc">🔢 Slot: A → Z</option>
        </select>
        <div style="display: flex; align-items: center; gap: 0.8rem;">
            <button id="clearFilters" class="clear-filters"><i class="fas fa-undo-alt"></i> Clear</button>
            <span id="resultCount" class="result-count"><?= count($slots) ?> slots</span>
        </div>
    </div>

    <!-- ========== PARKING SLOTS GRID (unchanged) ========== -->
    <div class="parking-grid" id="parkingGrid">
        <?php if (empty($slots)): ?>
            <div class="empty-message">
                <i class="fas fa-circle-exclamation"></i>
                <h3>No slots available</h3>
                <p style="color: #1e4a6b;">Please check back later or contact support.</p>
            </div>
        <?php else: ?>
            <?php foreach ($slots as $slot): 
                $typeIcon = 'fa-car'; $borderColor = '#3b82f6'; $typeColor = '#2563eb';
                if (strtolower($slot['slot_type']) == 'ev') { $typeIcon = 'fa-bolt'; $borderColor = '#10b981'; $typeColor = '#059669'; }
                elseif (strtolower($slot['slot_type']) == 'handicap') { $typeIcon = 'fa-wheelchair'; $borderColor = '#a855f7'; $typeColor = '#9333ea'; }
                elseif (strtolower($slot['slot_type']) == 'premium') { $typeIcon = 'fa-star'; $borderColor = '#f59e0b'; $typeColor = '#d97706'; }
                $area = getParkingArea($slot);
            ?>
            <div class="slot-card" data-type="<?= htmlspecialchars($slot['slot_type']) ?>" data-floor="<?= htmlspecialchars($slot['floor']) ?>" data-zone="<?= htmlspecialchars($slot['zone']) ?>" data-price="<?= $slot['hourly_rate'] ?>" data-slot="<?= htmlspecialchars($slot['slot_number']) ?>" data-area="<?= $area ?>" style="border-top-color: <?= $borderColor ?>;">
                <div class="slot-number"><?= htmlspecialchars($slot['slot_number']) ?><span class="slot-type-icon" style="color: <?= $typeColor ?>;"><i class="fas <?= $typeIcon ?>"></i></span></div>
                <?php if (!empty($slot['location_name'])): ?><div class="location-name"><i class="fas fa-building"></i> <?= htmlspecialchars($slot['location_name']) ?></div><?php endif; ?>
                <?php if (!empty($slot['address'])): ?><div class="address"><i class="fas fa-map-pin"></i> <?= htmlspecialchars($slot['address']) ?></div><?php endif; ?>
                <div class="slot-details"><span><i class="fas fa-layer-group"></i> Floor <?= htmlspecialchars($slot['floor']) ?></span><span><i class="fas fa-location-dot"></i> Zone <?= htmlspecialchars($slot['zone']) ?></span><span><i class="fas fa-tag"></i> <?= htmlspecialchars($slot['slot_type']) ?></span></div>
                <div class="slot-rate">NRP <?= number_format($slot['hourly_rate'], 2) ?> <small>/ hour</small></div>
                <?php if (!empty($slot['amenities'])): $amenities_list = explode(',', $slot['amenities']); ?>
                <div class="amenities-badges"><?php foreach ($amenities_list as $amenity): $amenity = trim($amenity); $icon = 'fa-circle-check'; if (stripos($amenity, 'EV') !== false) $icon = 'fa-bolt'; elseif (stripos($amenity, 'wheel') !== false) $icon = 'fa-wheelchair'; ?><span class="amenity-badge"><i class="fas <?= $icon ?>"></i> <?= $amenity ?></span><?php endforeach; ?></div>
                <?php endif; ?>
                <?php if (!empty($slot['distance_to_landmark'])): ?><div class="distance-badge"><i class="fas fa-walking"></i> <?= htmlspecialchars($slot['distance_to_landmark']) ?></div><?php endif; ?>
                <div class="status-badge"><i class="fas fa-circle"></i> <?= $slot['status'] ?></div>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="book.php?slot_id=<?= $slot['id'] ?>" style="text-decoration: none;"><button class="book-btn"><i class="fas fa-calendar-plus"></i> Book Now</button></a>
                <?php else: ?>
                    <button class="book-btn" onclick="window.location.href='login.php'"><i class="fas fa-sign-in-alt"></i> Login to Book</button>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- ========== FOR PROPERTY OWNERS (exactly like reference) ========== -->
    <div id="for-owners" class="property-owners">
        <div class="owners-grid">
            <div class="owners-content">
                <h2>Turn Your Empty Spaces <br><span>Into Revenue</span></h2>
                <p>Join goPark as a partner and monetize unused parking slots. Whether you have a single driveway or manage multiple garages, our platform helps maximize your space's potential.</p>
                <div class="partner-stats">
                    <div class="stat-item">
                        <div class="stat-label">Monthly overview</div>
                        <div class="stat-number">1200</div>
                        <div class="stat-change"><i class="fas fa-arrow-up"></i> +23% from last month</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-label">Total Revenue</div>
                        <div class="stat-number">$4,285</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-label">Occupancy Rate</div>
                        <div class="stat-number">87%</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-label">EV Revenue</div>
                        <div class="stat-number">$1,120</div>
                    </div>
                </div>
                <ul class="owners-features">
                    <li><i class="fas fa-chart-simple"></i> Easy Dashboard – Manage all your spaces, availability, and pricing in one place.</li>
                    <li><i class="fas fa-sliders"></i> Dynamic Pricing – Set prices based on demand, time of day, or special events.</li>
                    <li><i class="fas fa-bolt"></i> EV Revenue – Track additional revenue from EV charging stations.</li>
                    <li><i class="fas fa-clock"></i> Real-Time Analytics – Track performance live.</li>
                </ul>
                <button class="btn-owners"><i class="fas fa-handshake"></i> Partner Login</button>
            </div>
            <div class="owners-image">
                <img src="https://images.unsplash.com/photo-1560518883-ce09059eeffa?auto=format&fit=crop&w=800&q=80" alt="Parking owner dashboard">
            </div>
        </div>
    </div>

    <!-- ========== GOPARK FOOTER ========== -->
    <footer class="gopark-footer">
        <div class="footer-grid">
            <div class="footer-col">
                <h4>goPark</h4>
                <a href="#">Book Parking</a>
                <a href="#">Find Parking</a>
                <a href="#">EV Charging</a>
                <a href="#">For Owners</a>
            </div>
            <div class="footer-col">
                <h4>Support</h4>
                <a href="#">FAQ</a>
                <a href="#">Contact Us</a>
                <a href="#">Terms of Service</a>
                <a href="#">Privacy Policy</a>
            </div>
            <div class="footer-col">
                <h4>Partners</h4>
                <a href="#">Partner Dashboard</a>
                <a href="#">List Your Space</a>
                <a href="#">Pricing</a>
            </div>
            <div class="footer-col">
                <h4>Connect</h4>
                <a href="#"><i class="fab fa-facebook"></i> Facebook</a>
                <a href="#"><i class="fab fa-twitter"></i> Twitter</a>
                <a href="#"><i class="fab fa-instagram"></i> Instagram</a>
            </div>
        </div>
        <div class="footer-bottom">
            <p><i class="fas fa-parking"></i> goPark © <?= date('Y') ?> – Parking made easy. Anytime, anywhere.</p>
        </div>
    </footer>

    <!-- ========== JAVASCRIPT – FILTER, SORT, SEARCH (unchanged) ========== -->
    <script>
        (function() {
            "use strict";
            const grid = document.getElementById('parkingGrid');
            const cards = Array.from(document.querySelectorAll('.slot-card'));
            const resultCountSpan = document.getElementById('resultCount');
            const typeChips = document.querySelectorAll('.filter-chip[data-filter="type"]');
            const areaFilter = document.getElementById('areaFilter');
            const floorFilter = document.getElementById('floorFilter');
            const zoneFilter = document.getElementById('zoneFilter');
            const priceSlider = document.getElementById('priceSlider');
            const priceValue = document.getElementById('priceValue');
            const slotSearch = document.getElementById('slotSearch');
            const searchBtn = document.getElementById('searchBtn');
            const sortSelect = document.getElementById('sortSelect');
            const clearBtn = document.getElementById('clearFilters');

            let currentType = 'all';
            let currentArea = 'all';
            let currentFloor = 'all';
            let currentZone = 'all';
            let currentMaxPrice = 80;
            let currentSearch = '';
            let currentSort = 'default';

            function updatePriceLabel(value) {
                priceValue.textContent = `NRP ${value}`;
                currentMaxPrice = parseInt(value, 10);
                filterAndRender();
            }
            priceSlider.addEventListener('input', function(e) { updatePriceLabel(e.target.value); });

            function filterAndRender() {
                let visibleCount = 0;
                cards.forEach(card => {
                    const type = card.dataset.type;
                    const area = card.dataset.area;
                    const floor = card.dataset.floor;
                    const zone = card.dataset.zone;
                    const price = parseFloat(card.dataset.price);
                    const slotNum = card.dataset.slot.toLowerCase();
                    let show = true;
                    if (currentType !== 'all' && type !== currentType) show = false;
                    if (currentArea !== 'all' && area !== currentArea) show = false;
                    if (currentFloor !== 'all' && floor !== currentFloor) show = false;
                    if (currentZone !== 'all' && zone !== currentZone) show = false;
                    if (price > currentMaxPrice) show = false;
                    if (currentSearch.trim() !== '' && !slotNum.includes(currentSearch.toLowerCase())) show = false;
                    if (show) { card.classList.remove('fade-out'); visibleCount++; } else { card.classList.add('fade-out'); }
                });
                resultCountSpan.textContent = `${visibleCount} slot${visibleCount !== 1 ? 's' : ''}`;
                applySort();
            }

            function applySort() {
                const visibleCards = cards.filter(card => !card.classList.contains('fade-out'));
                visibleCards.forEach(card => card.remove());
                if (currentSort === 'price-asc') visibleCards.sort((a,b) => parseFloat(a.dataset.price) - parseFloat(b.dataset.price));
                else if (currentSort === 'price-desc') visibleCards.sort((a,b) => parseFloat(b.dataset.price) - parseFloat(a.dataset.price));
                else if (currentSort === 'slot-asc') visibleCards.sort((a,b) => a.dataset.slot.localeCompare(b.dataset.slot));
                else visibleCards.sort((a,b) => a.dataset.slot.localeCompare(b.dataset.slot));
                visibleCards.forEach(card => grid.appendChild(card));
            }

            typeChips.forEach(chip => chip.addEventListener('click', function() {
                typeChips.forEach(c => c.classList.remove('active'));
                this.classList.add('active');
                currentType = this.dataset.value;
                filterAndRender();
            }));
            areaFilter.addEventListener('change', function() { currentArea = this.value; filterAndRender(); });
            floorFilter.addEventListener('change', function() { currentFloor = this.value; filterAndRender(); });
            zoneFilter.addEventListener('change', function() { currentZone = this.value; filterAndRender(); });
            searchBtn.addEventListener('click', function() { currentSearch = slotSearch.value; filterAndRender(); });
            slotSearch.addEventListener('keyup', function(e) { if (e.key === 'Enter') { currentSearch = this.value; filterAndRender(); } });
            sortSelect.addEventListener('change', function() { currentSort = this.value; applySort(); filterAndRender(); });
            clearBtn.addEventListener('click', function() {
                typeChips.forEach(chip => { if (chip.dataset.value === 'all') chip.classList.add('active'); else chip.classList.remove('active'); });
                currentType = 'all';
                areaFilter.value = 'all'; currentArea = 'all';
                floorFilter.value = 'all'; currentFloor = 'all';
                zoneFilter.value = 'all'; currentZone = 'all';
                priceSlider.value = 80; updatePriceLabel(80);
                slotSearch.value = ''; currentSearch = '';
                sortSelect.value = 'default'; currentSort = 'default';
                filterAndRender();
            });
            updatePriceLabel(80);
            currentSort = 'slot-asc';
            sortSelect.value = 'slot-asc';
            filterAndRender();
            setTimeout(() => cards.forEach(c => c.style.transition = 'all 0.3s cubic-bezier(0.2, 0, 0, 1)'), 100);
        })();
    </script>

    <!-- Update map button (optional) -->
    <script>
        document.getElementById('updateMapBtn')?.addEventListener('click', function() {
            const dest = document.getElementById('destinationInput').value;
            if (dest.trim() !== '') alert(`Map would update to: ${dest}\n(Google Maps API integration requires a geocoding key.)`);
        });
    </script>
</body>
</html>