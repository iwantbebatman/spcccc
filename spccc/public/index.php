<?php
/**
 * Landing Page
 */
require_once(__DIR__ . '/../private/config/constants.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SPCC Clinic Management System</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;700&family=Syncopate:wght@400;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0066cc;
            --secondary-teal: #00a896;
            --accent-green: #2dd4bf;
            --light-bg: #f8fafb;
            --white: #ffffff;
            --text-dark: #1f2937;
            --text-gray: #6b7280;
            --border-gray: #e5e7eb;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        body {
            background-color: var(--white);
            color: var(--text-dark);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Modern Navigation */
        nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 5%;
            background: var(--white);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            
            border-bottom: 3px solid var(--secondary-teal);
        }

        .logo {
            font-family: 'Syncopate', sans-serif;
            font-weight: 700;
            letter-spacing: 2px;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
            text-transform: uppercase;
            color: var(--text-dark);
        }

        .logo span { 
            color: var(--secondary-teal);
        }

        .nav-links {
            display: flex;
            gap: 40px;
            list-style: none;
        }

        .nav-links a {
            text-decoration: none;
            color: var(--text-gray);
            font-size: 0.95rem;
            font-weight: 500;
            transition: 0.3s;
        }

        .nav-links a:hover { color: var(--secondary-teal); }

        .auth-buttons {
            display: flex;
            gap: 15px;
        }

        .btn-login {
            background: var(--secondary-teal);
            padding: 10px 24px;
            border-radius: 6px;
            color: var(--white);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: 0.3s;
        }

        .btn-login:hover {
            background: #0d9488;
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(0, 168, 150, 0.2);
        }

        /* Hero Section */
        .hero {
            margin-top: 70px;
            height: 600px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            background: linear-gradient(135deg, #f0f9ff 0%, #f0fdf4 100%);
            padding: 0 5%;
            position: relative;
        }

        .hero h1 {
            font-size: clamp(2rem, 8vw, 3.2rem);
            font-weight: 800;
            letter-spacing: 0px;
            margin-bottom: 15px;
            color: var(--text-dark);
        }

        .hero p {
            color: var(--text-gray);
            font-size: clamp(0.95rem, 3vw, 1.15rem);
            max-width: 600px;
            font-weight: 500;
        }

        .scroll-indicator {
            width: 40px;
            height: 40px;
            background: var(--secondary-teal);
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            position: absolute;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 20;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.6; }
        }

        /* Thumbnail Grid */
        .thumb-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            height: auto;
            width: 100%;
            padding: 40px 5%;
            gap: 20px;
            background: var(--light-bg);
        }

        @media (min-width: 768px) {
            .thumb-grid { grid-template-columns: repeat(6, 1fr); padding: 50px 5%; gap: 15px; }
        }

        .thumb {
            aspect-ratio: 16/9;
            background-size: cover;
            background-position: center;
            border-radius: 8px;
            border: 1px solid var(--border-gray);
            filter: grayscale(0.6) brightness(0.95);
            transition: 0.4s;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
        }

        .thumb:hover { 
            filter: grayscale(0) brightness(1);
            border-color: var(--secondary-teal);
            box-shadow: 0 8px 16px rgba(0, 168, 150, 0.15);
        }

        /* Content Sections */
        .content-section { 
            padding: 70px 5%; 
            background: var(--white);
        }

        .content-section h2 {
            text-align: center;
            font-size: clamp(1.5rem, 5vw, 2.2rem);
            margin-bottom: 15px;
            color: var(--text-dark);
            font-weight: 800;
        }

        .section-subtitle {
            text-align: center;
            color: var(--text-gray);
            font-size: 1rem;
            margin-bottom: 50px;
        }

        .grid-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 25px;
            margin-top: 40px;
        }

        @media (min-width: 768px) {
            .grid-container { grid-template-columns: repeat(3, 1fr); }
        }

        .card {
            background: var(--white);
            border: 1px solid var(--border-gray);
            padding: 40px;
            border-radius: 8px;
            transition: 0.3s;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
        }

        .card:hover { 
            border-color: var(--secondary-teal);
            box-shadow: 0 12px 24px rgba(0, 168, 150, 0.1);
            transform: translateY(-4px);
        }

        .card h3 {
            color: var(--secondary-teal);
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 1.5px;
            margin-bottom: 15px;
            font-weight: 700;
        }

        .card p {
            color: var(--text-gray);
            font-size: 0.95rem;
            line-height: 1.7;
        }

        /* Clinical Services Section */
        .content-section:has(h2:contains("Clinical")) {
            background: #f8fafb;
        }

        .services-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 25px;
            margin-top: 40px;
        }

        @media (min-width: 768px) {
            .services-grid { grid-template-columns: repeat(2, 1fr); }
        }

        .service-card {
            background: var(--white);
            border: 2px solid var(--border-gray);
            padding: 35px;
            border-radius: 8px;
            transition: 0.3s;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
        }

        .service-card:hover {
            border-color: var(--secondary-teal);
            box-shadow: 0 12px 24px rgba(0, 168, 150, 0.1);
        }

        .service-card h3 {
            color: var(--secondary-teal);
            font-size: 0.9rem;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-bottom: 12px;
            font-weight: 700;
        }

        .service-card p {
            color: var(--text-gray);
            font-size: 0.95rem;
            line-height: 1.7;
        }

        /* News Section */
        .news-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 25px;
            margin-top: 40px;
        }

        @media (min-width: 992px) {
            .news-grid { grid-template-columns: repeat(3, 1fr); }
        }

        .news-card {
            background: var(--white);
            border: 1px solid var(--border-gray);
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
            transition: 0.3s;
        }

        .news-card:hover {
            box-shadow: 0 12px 24px rgba(0, 168, 150, 0.1);
            transform: translateY(-4px);
        }

        .news-card-image {
            height: 160px;
            background: linear-gradient(135deg, #e0f2fe 0%, #ccfbf1 100%);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .news-card-content {
            padding: 25px;
        }

        .news-card-label {
            font-size: 0.7rem;
            color: var(--secondary-teal);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 8px;
            font-weight: 700;
        }

        .news-card h4 {
            color: var(--text-dark);
            font-size: 1rem;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .news-card p {
            color: var(--text-gray);
            font-size: 0.85rem;
            line-height: 1.6;
        }

        /* About Section */
        .about-section {
            background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
            padding: 70px 5%;
            display: grid;
            grid-template-columns: 1fr;
            gap: 50px;
            align-items: center;
        }

        @media (min-width: 992px) {
            .about-section { grid-template-columns: 1fr 1fr; }
        }

        .about-section h2 {
            font-size: clamp(1.5rem, 5vw, 2.2rem);
            margin-bottom: 20px;
            color: var(--text-dark);
            font-weight: 800;
        }

        .about-section p {
            color: var(--text-gray);
            font-size: 0.95rem;
            line-height: 1.8;
            margin-bottom: 20px;
        }

        .stats-container {
            margin-top: 30px;
            display: flex;
            flex-wrap: wrap;
            gap: 30px;
        }

        .stat-item {
            border-left: 4px solid var(--secondary-teal);
            padding-left: 20px;
        }

        .stat-item p:first-child {
            color: var(--secondary-teal);
            font-size: 2rem;
            font-weight: 800;
        }

        .stat-item p:last-child {
            color: var(--text-gray);
            font-size: 0.85rem;
        }

        .about-image {
            position: relative;
            height: 350px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(0, 168, 150, 0.08) 0%, rgba(0, 102, 204, 0.08) 100%);
            border-radius: 12px;
            border: 2px solid var(--border-gray);
        }

        /* Footer */
        footer {
            background: var(--text-dark);
            padding: 60px 5%;
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 40px;
        }

        @media (min-width: 768px) {
            footer { grid-template-columns: repeat(4, 1fr); }
        }

        .footer-col h4 {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: rgba(255, 255, 255, 0.6);
            margin-bottom: 20px;
            font-weight: 700;
        }

        .footer-col ul { list-style: none; }
        .footer-col ul li { margin-bottom: 12px; }
        .footer-col ul li a { 
            color: rgba(255, 255, 255, 0.7);
            text-decoration: none;
            font-size: 0.85rem;
            transition: 0.3s;
        }

        .footer-col ul li a:hover {
            color: var(--accent-green);
        }

        .footer-col p {
            color: rgba(255, 255, 255, 0.6);
            font-size: 0.85rem;
            line-height: 1.6;
        }

        @media (max-width: 480px) {
            footer { grid-template-columns: 1fr; }
            nav { padding: 15px 5%; }
            .nav-links { display: none; }
        }
    </style>
</head>
<body>

    <nav>
        <div class="logo">SPCC <span>CLINIC</span></div>
        <ul class="nav-links">
            <li><a href="#">Resources</a></li>
            <li><a href="#">Health Portal</a></li>
            <li><a href="#">About SPCC</a></li>
        </ul>
        <div class="auth-buttons">
            <a href="login.php" class="btn-login">Login</a>
        </div>
    </nav>

    <section class="hero">
        <h1>SPCC HEALTH SYSTEMS</h1>
        <p>Providing advanced medical management and student care for Systems Plus Computer College.</p>
        
        <div class="scroll-indicator">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="black"><path d="M7 10l5 5 5-5z"/></svg>
        </div>
    </section>

    <div class="thumb-grid">
        <div class="thumb" style="background-image: url('https://images.unsplash.com/photo-1576091160550-2173dba999ef?q=80&w=2070')"></div>
        <div class="thumb" style="background-image: url('https://images.unsplash.com/photo-1516549655169-df83a0774514?q=80&w=2070')"></div>
        <div class="thumb" style="background-image: url('https://images.unsplash.com/photo-1581091226825-a6a2a5aee158?q=80&w=2070')"></div>
        <div class="thumb" style="background-image: url('https://images.unsplash.com/photo-1579684385127-1ef15d508118?q=80&w=2080')"></div>
        <div class="thumb" style="background-image: url('https://images.unsplash.com/photo-1504813184591-01572f98c85f?q=80&w=2071')"></div>
        <div class="thumb" style="background-image: url('https://images.unsplash.com/photo-1551076805-e1869033e561?q=80&w=2070')"></div>
    </div>

    <section class="content-section">
        <div class="grid-container">
            <div class="card">
                <h3>Student Records</h3>
                <p style="font-size: 0.9rem; color: var(--text-gray);">Digitalized health clearances and medical history for the entire SPCC community.</p>
            </div>
            <div class="card">
                <h3>Emergency Care</h3>
                <p style="font-size: 0.9rem; color: var(--text-gray);">Real-time tracking of clinic visits and emergency medical responses on campus.</p>
            </div>
            <div class="card">
                <h3>Health Inventory</h3>
                <p style="font-size: 0.9rem; color: var(--text-gray);">Automated medicine and equipment supply management for the college clinic.</p>
            </div>
        </div>
    </section>

    <section class="content-section" style="background: #0a0a0a;">
        <h2 style="text-align: center; font-size: clamp(1.5rem, 5vw, 2rem); margin-bottom: 50px; text-transform: uppercase; letter-spacing: 3px;">Clinical Services</h2>
        <div class="services-grid">
            <div class="service-card">
                <h3 style="color: var(--accent-green); font-size: 0.85rem; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 15px;">General Consultation</h3>
                <p style="color: var(--text-gray); font-size: 0.95rem; line-height: 1.8;">Professional medical consultations for students and faculty.</p>
            </div>
            <div class="service-card">
                <h3 style="color: var(--accent-green); font-size: 0.85rem; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 15px;">Health Clearance</h3>
                <p style="color: var(--text-gray); font-size: 0.95rem; line-height: 1.8;">Medical clearance certificates for enrollment and sports.</p>
            </div>
            <div class="service-card">
                <h3 style="color: var(--accent-green); font-size: 0.85rem; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 15px;">Wellness Programs</h3>
                <p style="color: var(--text-gray); font-size: 0.95rem; line-height: 1.8;">Comprehensive health and wellness initiatives for the SPCC community.</p>
            </div>
            <div class="service-card">
                <h3 style="color: var(--accent-green); font-size: 0.85rem; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 15px;">Pharmacy Services</h3>
                <p style="color: var(--text-gray); font-size: 0.95rem; line-height: 1.8;">On-campus pharmacy with essential medications and supplies.</p>
            </div>
        </div>
    </section>

    <section class="content-section">
        <h2 style="text-align: center; font-size: clamp(1.5rem, 5vw, 2rem); margin-bottom: 15px; text-transform: uppercase; letter-spacing: 3px;">News & Updates</h2>
        <p style="text-align: center; color: var(--text-gray); margin-bottom: 50px;">Latest announcements from SPCC Clinic</p>
        <div class="news-grid">
            <div class="card" style="padding: 0; overflow: hidden;">
                <div style="height: 180px; background: linear-gradient(135deg, #1a3a1a 0%, #0d0d0d 100%); display: flex; align-items: center; justify-content: center;">
                    <svg width="60" height="60" viewBox="0 0 24 24" fill="none" stroke="var(--accent-green)" stroke-width="1"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                </div>
                <div style="padding: 25px;">
                    <p style="font-size: 0.7rem; color: var(--accent-green); text-transform: uppercase; margin-bottom: 10px;">Health Campaign</p>
                    <h4 style="color: white; font-size: 1rem; margin-bottom: 12px;">Mental Health Awareness</h4>
                    <p style="color: var(--text-gray); font-size: 0.85rem;">Free counseling sessions and stress management workshops.</p>
                </div>
            </div>
            <div class="card" style="padding: 0; overflow: hidden;">
                <div style="height: 180px; background: linear-gradient(135deg, #1a3a1a 0%, #0d0d0d 100%); display: flex; align-items: center; justify-content: center;">
                    <svg width="60" height="60" viewBox="0 0 24 24" fill="none" stroke="var(--accent-green)" stroke-width="1"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2z"/></svg>
                </div>
                <div style="padding: 25px;">
                    <p style="font-size: 0.7rem; color: var(--accent-green); text-transform: uppercase; margin-bottom: 10px;">Clinic Update</p>
                    <h4 style="color: white; font-size: 1rem; margin-bottom: 12px;">Extended Clinic Hours</h4>
                    <p style="color: var(--text-gray); font-size: 0.85rem;">Clinic is now open until 6 PM on weekdays.</p>
                </div>
            </div>
            <div class="card" style="padding: 0; overflow: hidden;">
                <div style="height: 180px; background: linear-gradient(135deg, #1a3a1a 0%, #0d0d0d 100%); display: flex; align-items: center; justify-content: center;">
                    <svg width="60" height="60" viewBox="0 0 24 24" fill="none" stroke="var(--accent-green)" stroke-width="1"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2z"/></svg>
                </div>
                <div style="padding: 25px;">
                    <p style="font-size: 0.7rem; color: var(--accent-green); text-transform: uppercase; margin-bottom: 10px;">Health Initiative</p>
                    <h4 style="color: white; font-size: 1rem; margin-bottom: 12px;">Vaccination Drive 2026</h4>
                    <p style="color: var(--text-gray); font-size: 0.85rem;">Annual immunization program now underway.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="about-section">
        <div>
            <h2 style="font-size: clamp(1.5rem, 5vw, 2.2rem); margin-bottom: 25px; text-transform: uppercase; letter-spacing: 2px;">About SPCC Clinic</h2>
            <p style="color: var(--text-gray); font-size: 0.95rem; line-height: 1.9; margin-bottom: 20px;">Providing comprehensive healthcare services to our student body with compassion and excellence.</p>
            <div class="stats-container">
                <div style="border-left: 3px solid var(--accent-green); padding-left: 15px;">
                    <p style="color: var(--accent-green); font-size: 1.8rem; font-weight: 700;">500+</p>
                    <p style="color: var(--text-gray); font-size: 0.85rem;">Monthly Patients</p>
                </div>
                <div style="border-left: 3px solid var(--accent-green); padding-left: 15px;">
                    <p style="color: var(--accent-green); font-size: 1.8rem; font-weight: 700;">24/7</p>
                    <p style="color: var(--text-gray); font-size: 0.85rem;">Support</p>
                </div>
            </div>
        </div>
        <div style="position: relative; height: 300px; display: flex; align-items: center; justify-content: center;">
            <div style="position: absolute; width: 100%; height: 100%; background: rgba(34,197,94,0.05); border-radius: 4px; border: 1px solid rgba(34,197,94,0.2);"></div>
            <svg width="80" height="80" viewBox="0 0 24 24" fill="none" stroke="var(--accent-green)" stroke-width="0.8"><path d="M12 2L2 12h3v8h14v-8h3L12 2z"/></svg>
        </div>
    </section>

    <footer>
        <div class="footer-col">
            <h4>Institution</h4>
            <ul>
                <li><a href="#">Overview</a></li>
                <li><a href="#">Mission</a></li>
                <li><a href="#">Contact</a></li>
            </ul>
        </div>
        <div class="footer-col">
            <h4>Services</h4>
            <ul>
                <li><a href="#">Consultation</a></li>
                <li><a href="#">Clearance</a></li>
                <li><a href="#">Pharmacy</a></li>
            </ul>
        </div>
        <div class="footer-col">
            <h4>Quick Links</h4>
            <ul>
                <li><a href="#">Portal</a></li>
                <li><a href="#">Emergency</a></li>
            </ul>
        </div>
        <div class="footer-col">
            <h4>Contact</h4>
            <p style="font-size: 0.8rem; color: #666;">SPCC Clinic Dept, 2026</p>
        </div>
    </footer>

</body>
</html>
