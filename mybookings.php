<?php
session_start();
require 'db.php';

$user_logged_in = isset($_SESSION['user_id']);
$location = 'samakhusi'; // only Samakhusi

// Get available slots
$available_slots = [];
$stmt = mysqli_prepare($conn, "SELECT * FROM parking_slots WHERE status = 'Available' AND location = ? ORDER BY floor, zone, slot_number");
mysqli_stmt_bind_param($stmt, 's', $location);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $available_slots[] = $row;
}

// Get stats
$stats = ['total_slots' => 0, 'available_slots' => 0, 'occupied_slots' => 0];
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total_slots,
                                      SUM(CASE WHEN status = 'Available' THEN 1 ELSE 0 END) as available_slots,
                                      SUM(CASE WHEN status = 'Occupied' THEN 1 ELSE 0 END) as occupied_slots
                               FROM parking_slots WHERE location = ?");
mysqli_stmt_bind_param($stmt, 's', $location);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$stats = mysqli_fetch_assoc($result);

// Get user's active booking
$active_booking = null;
if ($user_logged_in) {
    $stmt = mysqli_prepare($conn, "SELECT b.*, p.slot_number, p.hourly_rate
                                    FROM bookings b
                                    JOIN parking_slots p ON b.slot_id = p.id
                                    WHERE b.user_id = ? AND b.status = 'Active'
                                    LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $active_booking = mysqli_fetch_assoc($result);
    // Only show if end_time exists
    if ($active_booking && empty($active_booking['end_time'])) {
        $active_booking = null;
    }
}
?>
<?php if ($active_booking): 
    // --- QR code data (clean, URL-encoded) ---
    $qr_data = "Smart Parking Ticket\n"
             . "Booking ID: {$active_booking['id']}\n"
             . "Slot: {$active_booking['slot_number']}\n"
             . "Vehicle: {$active_booking['vehicle_number']}\n"
             . "End: " . date('Y-m-d H:i', strtotime($active_booking['end_time'])) . "\n"
             . "Location: Samakhusi";
    
    // Use api.qrserver.com – much more reliable
    $qr_url = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qr_data);
    
    // --- Prepare end_time for JavaScript (ISO 8601) ---
    $js_end_time = date('c', strtotime($active_booking['end_time']));
?>
<div class="active-booking-banner">
    <div>
        <h3><i class="fas fa-car"></i> Active Parking Booking</h3>
        <div class="booking-info">
            <div class="info-item">
                <span class="info-label">Parking Slot</span>
                <span class="info-value"><?= htmlspecialchars($active_booking['slot_number']) ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Vehicle Number</span>
                <span class="info-value"><?= htmlspecialchars($active_booking['vehicle_number']) ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Time Remaining</span>
                <span class="info-value" id="timeRemaining">Loading...</span>
            </div>
        </div>
    </div>
    <div style="display: flex; align-items: center; gap: 1.5rem;">
        <div class="qr-code">
            <img src="<?= $qr_url ?>" alt="Booking QR Code" title="Scan for entry">
        </div>
        <a href="mybookings.php" class="btn btn-outline">View Details</a>
    </div>
</div>

<!-- Timer Script (uses ISO date) -->
<script>
(function() {
    const endTime = new Date("<?= $js_end_time ?>").getTime();
    const timerElement = document.getElementById('timeRemaining');

    function updateTimeRemaining() {
        const now = new Date().getTime();
        const timeLeft = endTime - now;

        if (timeLeft <= 0) {
            timerElement.textContent = 'Expired';
            return;
        }

        const hours = Math.floor((timeLeft % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
        const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
        const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);

        timerElement.textContent = `${hours}h ${minutes}m ${seconds}s`;
    }

    updateTimeRemaining();
    setInterval(updateTimeRemaining, 1000);
})();
</script>
<?php endif; ?>

<!-- ========== REST OF YOUR PAGE (slots, stats, footer) ========== -->

<style>
    /* ---------- GLOBAL DESIGN TOKENS ---------- */
    :root {
        --primary: #1e3c72;
        --primary-light: #2a5298;
        --secondary: #00b4d8;
        --accent: #ff6b6b;
        --success: #06d6a0;
        --warning: #ffd166;
        --glass-bg: rgba(255, 255, 255, 0.1);
        --glass-border: rgba(255, 255, 255, 0.2);
        --glass-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        --text-light: #f8f9fa;
        --text-dark: #212529;
        --card-bg: rgba(255, 255, 255, 0.9);
        --transition: all 0.3s cubic-bezier(0.25, 0.46, 0.45, 0.94);
    }

    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        font-family: 'Poppins', sans-serif;
        background: linear-gradient(145deg, #0b2a3e 0%, #1a4a5f 100%);
        color: var(--text-light);
        line-height: 1.6;
        overflow-x: hidden;
        position: relative;
    }

    /* Animated background overlay */
    body::before {
        content: '';
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: url('https://images.unsplash.com/photo-1549399542-7e3f8b79c341?ixlib=rb-4.0.3&auto=format&fit=crop&w=1920&q=80') no-repeat center center/cover;
        filter: blur(8px) brightness(0.4);
        z-index: -2;
    }

    /* Custom scrollbar */
    ::-webkit-scrollbar {
        width: 10px;
    }
    ::-webkit-scrollbar-track {
        background: rgba(255,255,255,0.05);
    }
    ::-webkit-scrollbar-thumb {
        background: linear-gradient(45deg, var(--secondary), var(--primary-light));
        border-radius: 20px;
    }

    /* ---------- TYPOGRAPHY & UTILITIES ---------- */
    h1, h2, h3 {
        font-weight: 600;
        letter-spacing: -0.5px;
    }

    .container {
        max-width: 1400px;
        margin: 0 auto;
        padding: 0 5%;
    }

    /* ---------- NAVBAR (GLASS) ---------- */
    .navbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1.2rem 5%;
        background: rgba(10, 25, 47, 0.85);
        backdrop-filter: blur(12px);
        border-bottom: 1px solid rgba(255,255,255,0.1);
        position: sticky;
        top: 0;
        z-index: 1000;
        box-shadow: var(--glass-shadow);
    }

    .nav-brand {
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .logo-img {
        height: 45px;
        width: auto;
        filter: drop-shadow(0 4px 6px rgba(0,0,0,0.2));
    }

    .brand-text {
        font-size: 1.8rem;
        font-weight: 700;
        background: linear-gradient(135deg, #a0e7ff, #4facfe);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
    }

    .nav-links {
        display: flex;
        align-items: center;
        gap: 2rem;
    }

    .nav-links a, .nav-links span {
        color: white;
        text-decoration: none;
        font-weight: 500;
        transition: var(--transition);
        position: relative;
    }

    .nav-links a::after {
        content: '';
        position: absolute;
        bottom: -5px;
        left: 0;
        width: 0;
        height: 2px;
        background: var(--secondary);
        transition: width 0.3s;
    }

    .nav-links a:hover::after {
        width: 100%;
    }

    .btn {
        padding: 0.7rem 1.8rem;
        border-radius: 50px;
        font-weight: 600;
        border: none;
        cursor: pointer;
        transition: var(--transition);
        font-size: 0.95rem;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        box-shadow: 0 4px 14px rgba(0,0,0,0.2);
    }

    .btn-primary {
        background: linear-gradient(45deg, #4facfe, #00b4d8);
        color: white;
    }

    .btn-primary:hover {
        background: linear-gradient(45deg, #00b4d8, #4facfe);
        transform: translateY(-3px);
        box-shadow: 0 8px 25px rgba(0,180,216,0.4);
    }

    .btn-outline {
        background: transparent;
        border: 1.5px solid rgba(255,255,255,0.8);
        color: white;
        backdrop-filter: blur(5px);
    }

    .btn-outline:hover {
        background: white;
        color: var(--primary);
        border-color: white;
    }

    /* ---------- HERO SECTION ---------- */
    .hero {
        text-align: center;
        padding: 4rem 5% 2rem;
        animation: fadeInUp 1s ease;
    }
    

    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(40px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .hero h1 {
        font-size: 3.8rem;
        margin-bottom: 0.8rem;
        text-shadow: 0 5px 20px rgba(0,0,0,0.3);
        background: linear-gradient(to right, #fff, #caf0f8);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
    }

    .hero p {
        font-size: 1.3rem;
        max-width: 700px;
        margin: 0 auto 2rem;
        opacity: 0.95;
        color: #e0f2fe;
    }

    .location-badge {
        display: inline-block;
        padding: 0.8rem 2.2rem;
        background: rgba(255,255,255,0.12);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255,255,255,0.3);
        border-radius: 50px;
        font-weight: 600;
        font-size: 1.2rem;
        color: white;
        box-shadow: 0 8px 20px rgba(0,0,0,0.2);
        margin-bottom: 1.5rem;
    }

    /* ---------- STATS CARDS (GLASS) ---------- */
    .stats-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 2rem;
        margin: 3rem 0;
    }

    .stat-card {
        background: var(--glass-bg);
        backdrop-filter: blur(12px);
        border: 1px solid var(--glass-border);
        border-radius: 30px;
        padding: 2rem 1.5rem;
        text-align: center;
        box-shadow: var(--glass-shadow);
        transition: var(--transition);
        position: relative;
        overflow: hidden;
    }

    .stat-card::before {
        content: '';
        position: absolute;
        top: -50%;
        left: -50%;
        width: 200%;
        height: 200%;
        background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
        opacity: 0;
        transition: opacity 0.5s;
    }

    .stat-card:hover::before {
        opacity: 1;
    }

    .stat-card:hover {
        transform: translateY(-10px) scale(1.02);
        border-color: rgba(255,255,255,0.4);
    }

    .stat-card i {
        font-size: 2.5rem;
        background: linear-gradient(45deg, #4facfe, #00b4d8);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
        margin-bottom: 1rem;
    }

    .stat-number {
        font-size: 2.6rem;
        font-weight: 700;
        line-height: 1;
        margin-bottom: 0.3rem;
        color: white;
    }

    .stat-label {
        font-size: 1rem;
        opacity: 0.8;
        text-transform: uppercase;
        letter-spacing: 1.5px;
    }

    /* ---------- ACTIVE BOOKING BANNER (GRADIENT CARD) ---------- */
    .active-booking-banner {
        background: linear-gradient(105deg, #1a4a5f 0%, #0d3b4c 100%);
        border-radius: 30px;
        padding: 2rem;
        margin: 2rem 0;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1.5rem;
        border: 1px solid rgba(255,255,255,0.15);
        box-shadow: 0 20px 40px rgba(0,0,0,0.3);
        position: relative;
        overflow: hidden;
    }

    .active-booking-banner::after {
        content: '';
        position: absolute;
        top: -30%;
        right: -10%;
        width: 300px;
        height: 300px;
        background: radial-gradient(circle, rgba(0,180,216,0.2) 0%, transparent 70%);
        border-radius: 50%;
    }

    .booking-info {
        display: flex;
        gap: 2.5rem;
        flex-wrap: wrap;
    }

    .info-item {
        display: flex;
        flex-direction: column;
    }

    .info-label {
        font-size: 0.85rem;
        opacity: 0.75;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .info-value {
        font-size: 1.5rem;
        font-weight: 700;
        color: white;
    }

    .qr-code {
        background: white;
        padding: 0.8rem;
        border-radius: 16px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        transition: var(--transition);
        cursor: pointer;
    }

    .qr-code:hover {
        transform: scale(1.05);
    }

    .qr-code img {
        display: block;
        width: 130px;
        height: 130px;
        border-radius: 8px;
    }

    /* ---------- PARKING SLOTS GRID (NEUMORPHISM INSPIRED) ---------- */
    .parking-slots-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
        gap: 2rem;
        margin: 3rem 0;
    }

    .slot-card {
        background: var(--card-bg);
        backdrop-filter: blur(10px);
        border-radius: 24px;
        overflow: hidden;
        color: var(--text-dark);
        box-shadow: 0 15px 35px rgba(0,0,0,0.2);
        transition: var(--transition);
        display: flex;
        flex-direction: column;
        border: 1px solid rgba(255,255,255,0.3);
        animation: scaleIn 0.6s ease;
    }

    @keyframes scaleIn {
        from { opacity: 0; transform: scale(0.9); }
        to { opacity: 1; transform: scale(1); }
    }

    .slot-card:hover {
        transform: translateY(-12px);
        box-shadow: 0 30px 50px rgba(0,180,216,0.25);
    }

    .slot-header {
        background: linear-gradient(135deg, var(--primary), var(--primary-light));
        color: white;
        padding: 1.5rem;
        text-align: center;
        position: relative;
    }

    .slot-number {
        font-size: 2.2rem;
        font-weight: 700;
        margin-bottom: 0.2rem;
    }

    .location-name {
        font-size: 1.1rem;
        font-weight: 600;
        margin-bottom: 0.3rem;
    }

    .slot-details {
        padding: 1.5rem;
        background: white;
    }

    .detail-row {
        display: flex;
        justify-content: space-between;
        padding: 0.6rem 0;
        border-bottom: 1px dashed #dee2e6;
    }

    .detail-label {
        color: #495057;
        font-weight: 500;
    }

    .detail-value {
        font-weight: 600;
        color: var(--primary);
    }

    .amenities-section {
        padding: 0 1.5rem 0.5rem;
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        background: white;
    }

    .amenity-badge {
        background: #e7f5ff;
        padding: 0.3rem 1rem;
        border-radius: 50px;
        font-size: 0.75rem;
        font-weight: 600;
        color: #0369a1;
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        border: 1px solid #b9e0f7;
    }

    .slot-price {
        text-align: center;
        padding: 1rem;
        background: linear-gradient(to right, #f8f9fa, #e9ecef);
        margin: 0 1.5rem 1rem;
        border-radius: 12px;
        font-size: 1.4rem;
        font-weight: 700;
        color: var(--success);
    }

    .slot-actions {
        padding: 0 1.5rem 1.5rem;
        display: flex;
        gap: 1rem;
        background: white;
    }

    /* ---------- FILTER BAR (NEW) ---------- */
    .filter-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
        justify-content: center;
        margin: 2rem 0 1rem;
    }

    .filter-btn {
        padding: 0.5rem 1.5rem;
        border-radius: 30px;
        background: rgba(255,255,255,0.08);
        border: 1px solid rgba(255,255,255,0.2);
        color: white;
        font-weight: 500;
        transition: var(--transition);
        cursor: pointer;
        backdrop-filter: blur(5px);
    }

    .filter-btn.active, .filter-btn:hover {
        background: var(--secondary);
        border-color: white;
        color: white;
    }

    /* ---------- MODAL (DETAILS POPUP) ---------- */
    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.7);
        backdrop-filter: blur(8px);
        z-index: 2000;
        justify-content: center;
        align-items: center;
    }

    .modal-content {
        background: white;
        padding: 2rem;
        border-radius: 30px;
        max-width: 500px;
        width: 90%;
        color: var(--text-dark);
        box-shadow: 0 30px 60px rgba(0,0,0,0.4);
        animation: modalFade 0.3s;
    }

    @keyframes modalFade {
        from { opacity: 0; transform: scale(0.8); }
        to { opacity: 1; transform: scale(1); }
    }

    .close-modal {
        float: right;
        font-size: 2rem;
        cursor: pointer;
        color: #aaa;
        transition: color 0.2s;
    }
    .close-modal:hover { color: var(--accent); }

    /* ---------- FEATURES SECTION ---------- */
    .features {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 2rem;
        margin: 5rem 0;
    }

    .feature-card {
        background: var(--glass-bg);
        backdrop-filter: blur(10px);
        border: 1px solid var(--glass-border);
        border-radius: 30px;
        padding: 2rem;
        text-align: center;
        transition: var(--transition);
    }

    .feature-card:hover {
        transform: translateY(-8px);
        background: rgba(255,255,255,0.15);
    }

    .feature-card i {
        font-size: 2.8rem;
        background: linear-gradient(45deg, #4facfe, #00b4d8);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
        margin-bottom: 1.2rem;
    }

    /* ---------- FOOTER ---------- */
    .footer {
        text-align: center;
        padding: 3rem 5%;
        background: rgba(0, 0, 0, 0.6);
        backdrop-filter: blur(10px);
        border-top: 1px solid rgba(255,255,255,0.1);
        margin-top: 4rem;
    }

    /* ---------- RESPONSIVE ---------- */
    @media (max-width: 992px) {
        .hero h1 { font-size: 2.8rem; }
        .navbar { flex-direction: column; gap: 1rem; }
        .nav-links { flex-wrap: wrap; justify-content: center; }
        .active-booking-banner { flex-direction: column; text-align: center; }
        .booking-info { justify-content: center; }
    }

    @media (max-width: 576px) {
        .hero h1 { font-size: 2.2rem; }
        .stats-cards { grid-template-columns: 1fr; }
        .parking-slots-grid { grid-template-columns: 1fr; }
        .slot-actions { flex-direction: column; }
    }
</style>
<script>
    // ---------- GLOBAL STATE ----------
    let currentSlotData = {}; // for modal

    // ---------- PAGE LOAD ANIMATIONS ----------
    document.addEventListener('DOMContentLoaded', function() {
        // Stagger fade-in for cards
        const cards = document.querySelectorAll('.slot-card, .stat-card, .feature-card');
        cards.forEach((card, index) => {
            card.style.animationDelay = `${index * 0.1}s`;
        });

        // Intersection Observer for reveal animations
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, { threshold: 0.1 });

        document.querySelectorAll('.slot-card, .stat-card, .feature-card').forEach(el => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(30px)';
            el.style.transition = 'opacity 0.6s, transform 0.6s';
            observer.observe(el);
        });

        // Weather widget (Kathmandu)
        fetchWeather();
    });

    // ---------- FILTER SLOTS BY TYPE / FLOOR / ZONE ----------
    function filterSlots(filterType, value) {
        const slots = document.querySelectorAll('.slot-card');
        let visibleCount = 0;

        slots.forEach(slot => {
            let match = false;
            const typeEl = slot.querySelector('.detail-row:nth-child(3) .detail-value');
            const floorEl = slot.querySelector('.detail-row:nth-child(1) .detail-value');
            const zoneEl = slot.querySelector('.detail-row:nth-child(2) .detail-value');

            const slotType = typeEl ? typeEl.textContent.trim() : '';
            const slotFloor = floorEl ? floorEl.textContent.trim() : '';
            const slotZone = zoneEl ? zoneEl.textContent.trim() : '';

            if (filterType === 'all') match = true;
            else if (filterType === 'type') match = slotType === value;
            else if (filterType === 'floor') match = slotFloor.includes(value);
            else if (filterType === 'zone') match = slotZone.includes(value);

            slot.style.display = match ? 'flex' : 'none';
            if (match) visibleCount++;
        });

        // Update active filter button UI
        document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
        event.target.classList.add('active');

        // Show message if no slots
        const noSlotMsg = document.getElementById('noSlotMessage');
        if (visibleCount === 0) {
            if (!noSlotMsg) {
                const msg = document.createElement('div');
                msg.id = 'noSlotMessage';
                msg.className = 'stat-card';
                msg.style.gridColumn = '1 / -1';
                msg.innerHTML = '<i class="fas fa-parking"></i><h3>No slots match your filter</h3><p>Try another category.</p>';
                document.querySelector('.parking-slots-grid').appendChild(msg);
            }
        } else {
            if (noSlotMsg) noSlotMsg.remove();
        }
    }

    // ---------- SHOW SLOT DETAILS MODAL ----------
    function showSlotDetails(slotId) {
        // In real app, fetch details via AJAX. For demo, we use static data from card.
        const card = event.target.closest('.slot-card');
        if (!card) return;

        currentSlotData = {
            number: card.querySelector('.slot-number').textContent,
            floor: card.querySelector('.detail-row:nth-child(1) .detail-value').textContent,
            zone: card.querySelector('.detail-row:nth-child(2) .detail-value').textContent,
            type: card.querySelector('.detail-row:nth-child(3) .detail-value').textContent,
            rate: card.querySelector('.slot-price').textContent,
            amenities: Array.from(card.querySelectorAll('.amenity-badge')).map(b => b.textContent).join(', ') || 'None',
            distance: card.querySelector('.distance-badge') ? card.querySelector('.distance-badge').textContent : 'N/A'
        };

        // Populate modal
        document.getElementById('modalSlotNumber').textContent = currentSlotData.number;
        document.getElementById('modalFloor').textContent = currentSlotData.floor;
        document.getElementById('modalZone').textContent = currentSlotData.zone;
        document.getElementById('modalType').textContent = currentSlotData.type;
        document.getElementById('modalRate').textContent = currentSlotData.rate;
        document.getElementById('modalAmenities').textContent = currentSlotData.amenities;
        document.getElementById('modalDistance').textContent = currentSlotData.distance;

        document.getElementById('slotModal').style.display = 'flex';
    }

    function closeModal() {
        document.getElementById('slotModal').style.display = 'none';
    }

    // ---------- DOWNLOAD QR CODE ----------
    function downloadQR() {
        const qrImg = document.querySelector('.qr-code img');
        if (!qrImg) return;
        const link = document.createElement('a');
        link.href = qrImg.src;
        link.download = `parking_ticket_<?= $active_booking['id'] ?? 'ticket' ?>.png`;
        link.click();
    }

    // ---------- REAL-TIME COUNTDOWN WITH PROGRESS BAR ----------
    <?php if ($active_booking): ?>
    function initCountdown(endTimeISO) {
        const endTime = new Date(endTimeISO).getTime();
        const timerEl = document.getElementById('timeRemaining');
        const progressBar = document.getElementById('timeProgress');
        const totalDuration = endTime - new Date('<?= $active_booking['start_time'] ?? $active_booking['end_time'] ?>').getTime(); // approximate

        function update() {
            const now = new Date().getTime();
            const timeLeft = endTime - now;

            if (timeLeft <= 0) {
                timerEl.textContent = 'Expired';
                if (progressBar) progressBar.style.width = '0%';
                return;
            }

            const hours = Math.floor(timeLeft / (1000 * 60 * 60));
            const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);
            timerEl.textContent = `${hours}h ${minutes}m ${seconds}s`;

            if (progressBar) {
                const percentLeft = (timeLeft / totalDuration) * 100;
                progressBar.style.width = Math.max(0, percentLeft) + '%';
            }
        }

        update();
        setInterval(update, 1000);
    }

    // Start countdown with ISO date from PHP
    initCountdown("<?= date('c', strtotime($active_booking['end_time'])) ?>");
    <?php endif; ?>

    // ---------- WEATHER WIDGET (Kathmandu) ----------
    function fetchWeather() {
        const apiKey = 'YOUR_OPENWEATHER_API_KEY'; // Replace with real key
        const city = 'Kathmandu';
        const url = `https://api.openweathermap.org/data/2.5/weather?q=${city}&units=metric&appid=${apiKey}`;

        // For demo, use static data if no key
        if (apiKey === 'YOUR_OPENWEATHER_API_KEY') {
            document.getElementById('weatherWidget').innerHTML = '13°C Mostly cloudy';
            return;
        }

        fetch(url)
            .then(response => response.json())
            .then(data => {
                const temp = Math.round(data.main.temp);
                const desc = data.weather[0].description;
                document.getElementById('weatherWidget').innerHTML = `${temp}°C ${desc}`;
            })
            .catch(() => {
                document.getElementById('weatherWidget').innerHTML = '13°C Mostly cloudy';
            });
    }

    // ---------- SMOOTH SCROLL ----------
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            document.querySelector(this.getAttribute('href')).scrollIntoView({
                behavior: 'smooth'
            });
        });
    });

    // ---------- QR DOWNLOAD ON CLICK ----------
    document.addEventListener('click', function(e) {
        if (e.target.closest('.qr-code')) {
            downloadQR();
        }
    });

    // ---------- CLOSE MODAL WHEN CLICK OUTSIDE ----------
    window.onclick = function(event) {
        const modal = document.getElementById('slotModal');
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    }
</script>
<script>
    // ---------- GLOBAL STATE ----------
    let currentSlotData = {}; // for modal

    // ---------- PAGE LOAD ANIMATIONS ----------
    document.addEventListener('DOMContentLoaded', function() {
        // Stagger fade-in for cards
        const cards = document.querySelectorAll('.slot-card, .stat-card, .feature-card');
        cards.forEach((card, index) => {
            card.style.animationDelay = `${index * 0.1}s`;
        });

        // Intersection Observer for reveal animations
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, { threshold: 0.1 });

        document.querySelectorAll('.slot-card, .stat-card, .feature-card').forEach(el => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(30px)';
            el.style.transition = 'opacity 0.6s, transform 0.6s';
            observer.observe(el);
        });

        // Weather widget (Kathmandu)
        fetchWeather();
    });

    // ---------- FILTER SLOTS BY TYPE / FLOOR / ZONE ----------
    function filterSlots(filterType, value) {
        const slots = document.querySelectorAll('.slot-card');
        let visibleCount = 0;

        slots.forEach(slot => {
            let match = false;
            const typeEl = slot.querySelector('.detail-row:nth-child(3) .detail-value');
            const floorEl = slot.querySelector('.detail-row:nth-child(1) .detail-value');
            const zoneEl = slot.querySelector('.detail-row:nth-child(2) .detail-value');

            const slotType = typeEl ? typeEl.textContent.trim() : '';
            const slotFloor = floorEl ? floorEl.textContent.trim() : '';
            const slotZone = zoneEl ? zoneEl.textContent.trim() : '';

            if (filterType === 'all') match = true;
            else if (filterType === 'type') match = slotType === value;
            else if (filterType === 'floor') match = slotFloor.includes(value);
            else if (filterType === 'zone') match = slotZone.includes(value);

            slot.style.display = match ? 'flex' : 'none';
            if (match) visibleCount++;
        });

        // Update active filter button UI
        document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
        event.target.classList.add('active');

        // Show message if no slots
        const noSlotMsg = document.getElementById('noSlotMessage');
        if (visibleCount === 0) {
            if (!noSlotMsg) {
                const msg = document.createElement('div');
                msg.id = 'noSlotMessage';
                msg.className = 'stat-card';
                msg.style.gridColumn = '1 / -1';
                msg.innerHTML = '<i class="fas fa-parking"></i><h3>No slots match your filter</h3><p>Try another category.</p>';
                document.querySelector('.parking-slots-grid').appendChild(msg);
            }
        } else {
            if (noSlotMsg) noSlotMsg.remove();
        }
    }

    // ---------- SHOW SLOT DETAILS MODAL ----------
    function showSlotDetails(slotId) {
        // In real app, fetch details via AJAX. For demo, we use static data from card.
        const card = event.target.closest('.slot-card');
        if (!card) return;

        currentSlotData = {
            number: card.querySelector('.slot-number').textContent,
            floor: card.querySelector('.detail-row:nth-child(1) .detail-value').textContent,
            zone: card.querySelector('.detail-row:nth-child(2) .detail-value').textContent,
            type: card.querySelector('.detail-row:nth-child(3) .detail-value').textContent,
            rate: card.querySelector('.slot-price').textContent,
            amenities: Array.from(card.querySelectorAll('.amenity-badge')).map(b => b.textContent).join(', ') || 'None',
            distance: card.querySelector('.distance-badge') ? card.querySelector('.distance-badge').textContent : 'N/A'
        };

        // Populate modal
        document.getElementById('modalSlotNumber').textContent = currentSlotData.number;
        document.getElementById('modalFloor').textContent = currentSlotData.floor;
        document.getElementById('modalZone').textContent = currentSlotData.zone;
        document.getElementById('modalType').textContent = currentSlotData.type;
        document.getElementById('modalRate').textContent = currentSlotData.rate;
        document.getElementById('modalAmenities').textContent = currentSlotData.amenities;
        document.getElementById('modalDistance').textContent = currentSlotData.distance;

        document.getElementById('slotModal').style.display = 'flex';
    }

    function closeModal() {
        document.getElementById('slotModal').style.display = 'none';
    }

    // ---------- DOWNLOAD QR CODE ----------
    function downloadQR() {
        const qrImg = document.querySelector('.qr-code img');
        if (!qrImg) return;
        const link = document.createElement('a');
        link.href = qrImg.src;
        link.download = `parking_ticket_<?= $active_booking['id'] ?? 'ticket' ?>.png`;
        link.click();
    }

    // ---------- REAL-TIME COUNTDOWN WITH PROGRESS BAR ----------
    <?php if ($active_booking): ?>
    function initCountdown(endTimeISO) {
        const endTime = new Date(endTimeISO).getTime();
        const timerEl = document.getElementById('timeRemaining');
        const progressBar = document.getElementById('timeProgress');
        const totalDuration = endTime - new Date('<?= $active_booking['start_time'] ?? $active_booking['end_time'] ?>').getTime(); // approximate

        function update() {
            const now = new Date().getTime();
            const timeLeft = endTime - now;

            if (timeLeft <= 0) {
                timerEl.textContent = 'Expired';
                if (progressBar) progressBar.style.width = '0%';
                return;
            }

            const hours = Math.floor(timeLeft / (1000 * 60 * 60));
            const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);
            timerEl.textContent = `${hours}h ${minutes}m ${seconds}s`;

            if (progressBar) {
                const percentLeft = (timeLeft / totalDuration) * 100;
                progressBar.style.width = Math.max(0, percentLeft) + '%';
            }
        }

        update();
        setInterval(update, 1000);
    }

    // Start countdown with ISO date from PHP
    initCountdown("<?= date('c', strtotime($active_booking['end_time'])) ?>");
    <?php endif; ?>

    // ---------- WEATHER WIDGET (Kathmandu) ----------
    function fetchWeather() {
        const apiKey = 'YOUR_OPENWEATHER_API_KEY'; // Replace with real key
        const city = 'Kathmandu';
        const url = `https://api.openweathermap.org/data/2.5/weather?q=${city}&units=metric&appid=${apiKey}`;

        // For demo, use static data if no key
        if (apiKey === 'YOUR_OPENWEATHER_API_KEY') {
            document.getElementById('weatherWidget').innerHTML = '13°C Mostly cloudy';
            return;
        }

        fetch(url)
            .then(response => response.json())
            .then(data => {
                const temp = Math.round(data.main.temp);
                const desc = data.weather[0].description;
                document.getElementById('weatherWidget').innerHTML = `${temp}°C ${desc}`;
            })
            .catch(() => {
                document.getElementById('weatherWidget').innerHTML = '13°C Mostly cloudy';
            });
    }

    // ---------- SMOOTH SCROLL ----------
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            document.querySelector(this.getAttribute('href')).scrollIntoView({
                behavior: 'smooth'
            });
        });
    });

    // ---------- QR DOWNLOAD ON CLICK ----------
    document.addEventListener('click', function(e) {
        if (e.target.closest('.qr-code')) {
            downloadQR();
        }
    });

    // ---------- CLOSE MODAL WHEN CLICK OUTSIDE ----------
    window.onclick = function(event) {
        const modal = document.getElementById('slotModal');
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    }
</script>