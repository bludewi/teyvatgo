<?php
require_once 'db.php';

$pkgRows = $pdo->query("
    SELECT package_code, nation_name, duration, base_price, slots, stops, image_path
    FROM packages
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>About Us | Teyvat Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@700&family=Freeman&family=Inter:wght@500;600;700;800&family=Roboto+Slab:wght@900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>

<body>
  <div class="header-wrapper">
    <header class="navbar">
      <a href="about.php" class="logo">
        <svg class="brand-icon" viewBox="0 0 44 30" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
          <defs>
            <linearGradient id="forward-icon" x1="0" y1="0" x2="0" y2="30" gradientUnits="userSpaceOnUse">
              <stop offset="0%" stop-color="#83aae8" />
              <stop offset="100%" stop-color="#0d3b73" />
            </linearGradient>
          </defs>
          <path d="M2 4.5C2 2.6 4.1 1.5 5.7 2.5L22.5 13C24 13.9 24 16.1 22.5 17L5.7 27.5C4.1 28.5 2 27.4 2 25.5V4.5Z" fill="url(#forward-icon)" />
          <path d="M18 4.5C18 2.6 20.1 1.5 21.7 2.5L38.5 13C40 13.9 40 16.1 38.5 17L21.7 27.5C20.1 28.5 18 27.4 18 25.5V4.5Z" fill="url(#forward-icon)" />
        </svg>
        <span class="brand-text">teyvat<span class="brand-highlight">go</span></span>
      </a>

      <nav class="nav-links">
        <details class="destination-menu">
          <summary>DESTINATIONS</summary>
          <div class="destination-dropdown">
            <a href="mondstadt.php">MONDSTADT</a>
            <a href="liyue.php">LIYUE</a>
            <a href="inazuma.php">INAZUMA</a>
            <a href="sumeru.php">SUMERU</a>
            <a href="fontaine.php">FONTAINE</a>
            <a href="natlan.php">NATLAN</a>
            <a href="snezhnaya.php">SNEZHNAYA</a>
          </div>
        </details>

        <a href="about.php">ABOUT US</a>
        <a href="bookings.php">MY BOOKINGS</a>
        <a href="about.php#contact" class="btn-contact">CONTACT</a>

        <details class="profile-menu">
          <summary aria-label="Profile menu">
            <svg class="profile-avatar-icon" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <circle cx="18" cy="18" r="16" stroke="currentColor" stroke-width="2.6" />
              <circle cx="18" cy="13.5" r="5" fill="currentColor" />
              <path d="M8.5 29.2C10.6 25.4 14.1 23.5 18 23.5C21.9 23.5 25.4 25.4 27.5 29.2C24.9 31.8 21.6 33.4 18 33.4C14.4 33.4 11.1 31.8 8.5 29.2Z" fill="currentColor" />
            </svg>
            <span class="profile-name">
              <?= !empty($_SESSION['user_id']) ? e($_SESSION['full_name'] ?? 'Traveler') : 'Guest' ?>
            </span>
          </summary>

          <div class="profile-dropdown">
            <?php if (!empty($_SESSION['user_id'])): ?>
              <?php if (($_SESSION['role'] ?? '') === 'Director'): ?>
                <a href="director.php">DIRECTOR CONSOLE</a>
              <?php endif; ?>
              <a href="logout.php" class="profile-logout-link">LOGOUT</a>
            <?php else: ?>
              <a href="login.php">LOGIN</a>
              <a href="register.php">SIGN UP</a>
            <?php endif; ?>
          </div>
        </details>
      </nav>
    </header>
  </div>

  <?php if (!empty($_SESSION['flash'])): ?>
    <?php if (!empty($_SESSION['flash']['reservation_created'])): ?>
      <div class="reservation-success-modal" role="dialog" aria-modal="true" aria-labelledby="reservation-success-heading" aria-describedby="reservation-success-message">
        <div class="reservation-success-content">
          <div class="reservation-success-heading">
            <svg class="reservation-success-icon" viewBox="0 0 48 48" fill="none" aria-hidden="true">
              <circle cx="24" cy="24" r="21.5" stroke="currentColor" stroke-width="2" />
              <path d="m14 24 7 7 14-15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <h2 id="reservation-success-heading">RESERVATION CONFIRMED!</h2>
          </div>
          <p id="reservation-success-message">Thank you for booking with TeyvatGo. We sent you an email with your trip details to your email address.</p>
          <div class="reservation-success-actions">
            <button type="button" class="reservation-success-close">Close</button>
            <a href="bookings.php" class="reservation-success-bookings">Your Bookings</a>
          </div>
        </div>
      </div>
    <?php elseif (($_SESSION['flash']['type'] ?? '') === 'success'): ?>
      <div class="inquiry-success-modal" role="dialog" aria-modal="true" aria-labelledby="inquiry-success-heading" aria-describedby="inquiry-success-message">
        <div class="inquiry-success-content">
          <h2 id="inquiry-success-heading">INQUIRY SENT!</h2>
          <p id="inquiry-success-message">We received your question and will reply to your email shortly.</p>
          <button type="button" class="inquiry-success-close">Close</button>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <div class="page-scroll">
    <main>
      <!-- About Us Hero Section -->
      <section class="hero-about">
        <div class="hero-about-content">
          <h1 class="hero-about-title">Travel With Teyvat Go</h1>
          <p class="hero-about-text">
            Teyvat Go is a travel agency built on firsthand knowledge of all seven
            nations. Our itineraries are built on firsthand knowledge of each
            destination, giving travelers a reliable and well-planned way to
            experience the region. We serve travelers of all experience levels,
            from first-time visitors to seasoned explorers.
          </p>
          <a href="#trips" class="btn-hero-pill">Explore All Packages</a>
        </div>
      </section>

      <!-- Our Journey Across Teyvat Section -->
      <section class="journey-section">
        <div class="journey-container">
          <h2 class="journey-title">Our Journey Across Teyvat</h2>

          <div class="journey-story">
            <p>
              What began as one traveler's dream to explore every corner of Teyvat
              soon became a passion for sharing those adventures with others. From
              the wind-swept plains of Mondstadt and the bustling harbors of Liyue
              to the electrifying streets of Inazuma, every nation offered
              unforgettable stories, cultures, and experiences that deserved to be
              discovered.
            </p>
            <p>
              Inspired by these journeys, TeyvatGo was created to help fellow
              adventurers experience the wonders of Teyvat in a deeper and more
              meaningful way. We believe travel is more than reaching a destination.
              It's about tasting local delicacies, meeting remarkable people,
              uncovering hidden gems, and creating memories that last a lifetime.
            </p>
            <p>
              Today, our mission remains simple: to turn every trip into an
              unforgettable adventure. Whether you're taking your first journey or
              embarking on your hundredth, we're here to guide you through the
              beauty, culture, and magic that make every nation in Teyvat unique.
            </p>
          </div>

          <div class="journey-gallery">
            <figure class="journey-frame frame-left">
              <div class="photo-inner">
                <img src="images/journey-1.webp" alt="Aerial view of Starfell Lake and Statue of The Seven in Mondstadt" loading="lazy">
              </div>
            </figure>

            <figure class="journey-frame frame-center">
              <div class="photo-inner">
                <img src="images/journey-2.webp" alt="Lush forest waterfall cascading into a clear pool in Teyvat" loading="lazy">
              </div>
            </figure>

            <figure class="journey-frame frame-right">
              <div class="photo-inner">
                <img src="images/journey-3.webp" alt="Panoramic view of Cider Lake and distant cliffs" loading="lazy">
              </div>
            </figure>
          </div>
        </div>
      </section>

      <!-- Which Trip Calls You? Section -->
      <section id="trips" class="trips-section">
        <div class="trips-container">
          <h2 class="trips-title">Which Trip Calls You?</h2>

          <!-- Nation Filter Pills -->
          <div class="trip-filters" role="tablist" aria-label="Filter packages by nation">
            <button type="button" class="filter-pill active" data-filter="all">All</button>
            <button type="button" class="filter-pill" data-filter="mondstadt">Mondstadt</button>
            <button type="button" class="filter-pill" data-filter="liyue">Liyue</button>
            <button type="button" class="filter-pill" data-filter="inazuma">Inazuma</button>
            <button type="button" class="filter-pill" data-filter="sumeru">Sumeru</button>
            <button type="button" class="filter-pill" data-filter="fontaine">Fontaine</button>
            <button type="button" class="filter-pill" data-filter="natlan">Natlan</button>
            <button type="button" class="filter-pill" data-filter="snezhnaya">Snezhnaya</button>
          </div>

          <!-- Package Carousel -->
          <div class="trip-carousel">
            <button type="button" class="carousel-arrow" id="prev-trip" aria-label="Previous trip">&lt;</button>

            <article class="trip-card" id="trip-card">
              <div class="trip-media">
                <img id="trip-img" src="images/mondstadt-hero.webp" alt="View of Mondstadt City across Cider Lake">
              </div>

              <div class="trip-info">
                <h3 id="trip-heading">Mondstadt / MOND-01</h3>

                <div class="trip-specs">
                  <p>Base price: <span id="trip-price">12,500 PHP per person</span></p>
                  <p>Duration: <span id="trip-duration">3 days / 2 nights</span></p>
                  <p>Stops: <span id="trip-stops">Cider Lake, Windrise, Cathedral</span></p>
                </div>

                <div class="trip-actions">
                  <a href="mondstadt.php" id="trip-view-btn" class="btn-trip-view">View More</a>
                  <a href="book.php?package=MOND-01" id="trip-book-btn" class="btn-trip-book">Book Now</a>
                </div>
              </div>
            </article>

            <button type="button" class="carousel-arrow" id="next-trip" aria-label="Next trip">&gt;</button>
          </div>

          <!-- Pagination Dots -->
          <div class="trip-dots" id="trip-dots" aria-label="Trip slide indicators">
            <button type="button" class="trip-dot active" data-index="0" aria-label="Slide 1: Mondstadt"></button>
            <button type="button" class="trip-dot" data-index="1" aria-label="Slide 2: Liyue"></button>
            <button type="button" class="trip-dot" data-index="2" aria-label="Slide 3: Inazuma"></button>
            <button type="button" class="trip-dot" data-index="3" aria-label="Slide 4: Sumeru"></button>
            <button type="button" class="trip-dot" data-index="4" aria-label="Slide 5: Fontaine"></button>
            <button type="button" class="trip-dot" data-index="5" aria-label="Slide 6: Natlan"></button>
            <button type="button" class="trip-dot" data-index="6" aria-label="Slide 7: Snezhnaya"></button>
          </div>
        </div>
      </section>

      <!-- Quick Question / Contact Section -->
      <section id="contact" class="contact-section">
        <div class="contact-container">
          <header class="contact-header">
            <h2>Have a quick question?</h2>
            <p>
              Need more information about our tours, packages, or destinations?
              Our team is ready to help you plan the perfect journey across Teyvat.
            </p>
          </header>

          <?php if (!empty($_SESSION['flash']) && ($_SESSION['flash']['type'] ?? '') === 'error'): ?>
            <p style="text-align: center; font-weight: 700; margin-bottom: 1.25rem; color: #ffd4d4;">
              <?= e($_SESSION['flash']['text']) ?>
            </p>
          <?php endif; ?>
          <?php unset($_SESSION['flash']); ?>

          <form class="contact-form" action="inquire.php" method="post" novalidate>
            <div class="form-grid">
              <div class="form-group">
                <label for="first-name">First Name</label>
                <input type="text" id="first-name" name="first_name" placeholder="Ex. Jane" required>
              </div>

              <div class="form-group">
                <label for="last-name">Last Name</label>
                <input type="text" id="last-name" name="last_name" placeholder="Ex. Smith" required>
              </div>

              <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" placeholder="example@gmail.com" required>
              </div>

              <div class="form-group">
                <label for="subject">Subject</label>
                <input type="text" id="subject" name="subject" placeholder="What is your concern?" required>
              </div>

              <div class="form-group full-width">
                <label for="comments">Comments and Questions</label>
                <textarea id="comments" name="comments" placeholder="Ask your question here...." required></textarea>
              </div>
            </div>

            <button type="submit" class="btn-submit">Submit</button>
          </form>
        </div>
      </section>

      <!-- The Traveler Behind Teyvat Go Section -->
      <section class="founder-section">
        <div class="founder-container">
          <div class="founder-text">
            <h2>The Traveler Behind<br>Teyvat Go</h2>
            <p>
              “I’ve always believed that the best way to understand Teyvat is to
              experience it firsthand. Over the years, I’ve traveled across all
              seven nations, exploring famous landmarks, discovering hidden gems,
              tasting local cuisines, and learning about the unique cultures that
              make each region special. Along the way, I realized that these
              incredible experiences were too good to keep to myself, so I created
              TeyvatGo to share them with fellow adventurers. Every travel package
              we offer is inspired by places I’ve personally explored, carefully
              designed to help you experience the beauty, wonder, and unforgettable
              moments that made me fall in love with Teyvat.”
            </p>
          </div>

          <figure class="founder-profile">
            <img src="images/alhaitham.webp" alt="Chibi backpacker avatar representing Alhaitham" loading="lazy">
            <figcaption>Alhaitham</figcaption>
          </figure>
        </div>
      </section>
    </main>

    <footer class="site-footer">
      <div class="footer-container">
        <div class="footer-brand-col">
          <a href="about.php" class="footer-logo">
            <svg class="footer-brand-icon" viewBox="0 0 44 30" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <defs>
                <linearGradient id="footer-forward-icon" x1="0" y1="0" x2="0" y2="30" gradientUnits="userSpaceOnUse">
                  <stop offset="0%" stop-color="#83aae8" />
                  <stop offset="100%" stop-color="#0d3b73" />
                </linearGradient>
              </defs>
              <path d="M2 4.5C2 2.6 4.1 1.5 5.7 2.5L22.5 13C24 13.9 24 16.1 22.5 17L5.7 27.5C4.1 28.5 2 27.4 2 25.5V4.5Z" fill="url(#footer-forward-icon)" />
              <path d="M18 4.5C18 2.6 20.1 1.5 21.7 2.5L38.5 13C40 13.9 40 16.1 38.5 17L21.7 27.5C20.1 28.5 18 27.4 18 25.5V4.5Z" fill="url(#footer-forward-icon)" />
            </svg>
            <span class="footer-brand-text">teyvat<span class="brand-highlight">go</span></span>
          </a>

          <div class="footer-contact">
            <p>Tel : 09451236789</p>
            <p>Email : teyvatgo@gmail.com</p>
            <p>Address : West Wind Boulevard, Knights<br>Quarter, Mondstadt City, Teyvat 1001</p>
          </div>
        </div>

        <div class="footer-links-col">
          <h3>DESTINATIONS</h3>
          <ul>
            <li><a href="mondstadt.php">MONDSTADT</a></li>
            <li><a href="liyue.php">LIYUE</a></li>
            <li><a href="inazuma.php">INAZUMA</a></li>
            <li><a href="sumeru.php">SUMERU</a></li>
            <li><a href="fontaine.php">FONTAINE</a></li>
            <li><a href="natlan.php">NATLAN</a></li>
            <li><a href="snezhnaya.php">SNEZHNAYA</a></li>
          </ul>
        </div>

        <div class="footer-social-col">
          <ul class="footer-primary-links">
            <li><a href="about.php">ABOUT US</a></li>
            <li><a href="bookings.php">MY BOOKINGS</a></li>
            <li><a href="#contact">CONTACT</a></li>
          </ul>

          <div class="footer-connect">
            <h3>CONNECT WITH US</h3>
            <div class="social-icons">
              <a href="https://www.facebook.com/" target="_blank" rel="noopener noreferrer" aria-label="Teyvat Go on Facebook">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3v3h-3v6.95c5.05-.5 9-4.76 9-9.95z"/>
                </svg>
              </a>
              <a href="https://www.instagram.com/" target="_blank" rel="noopener noreferrer" aria-label="Teyvat Go on Instagram">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect>
                  <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path>
                  <line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line>
                </svg>
              </a>
              <a href="https://www.tiktok.com/" target="_blank" rel="noopener noreferrer" aria-label="Teyvat Go on TikTok">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-5.2 1.74 2.89 2.89 0 0 1 2.31-4.64 2.93 2.93 0 0 1 .88.13V9.4a6.84 6.84 0 0 0-1-.05A6.33 6.33 0 0 0 5 20.1a6.34 6.34 0 0 0 10.86-4.43v-7a8.16 8.16 0 0 0 4.77 1.52v-3.4a4.85 4.85 0 0 1-1-.1z"/>
                </svg>
              </a>
            </div>
          </div>
        </div>
      </div>

      <div class="footer-bottom">
        <p>&copy; 2026 All Rights Reserved | Teyvat Go</p>
      </div>
    </footer>
  </div>

  <script>
    window.TEYVAT_PACKAGES = <?= json_encode($pkgRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
  <script src="script.js?v=<?= filemtime('script.js') ?>"></script>
</body>
</html>