<?php
require_once 'db.php';

$pkgStmt = $pdo->prepare("SELECT * FROM packages WHERE package_code = :code LIMIT 1");
$pkgStmt->execute([':code' => 'LIYUE-02']);
$pkg = $pkgStmt->fetch();

$slotsLeft    = (int)($pkg['slots'] ?? 0);
$displayPrice = number_format((float)($pkg['base_price'] ?? 15000), 0);
$durationText = $pkg['duration'] ?? '4 days / 3 nights';
$packageCode  = $pkg['package_code'] ?? 'LIYUE-02';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Teyvat Go | Liyue</title>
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

  <div class="page-scroll">
    <main>
      <section class="hero-destination hero-liyue">
        <div class="hero-content">
          <p class="hero-tagline">"The Harbor of Stone and Commerce"</p>
          <h1 class="hero-title">LIYUE</h1>
          <p class="hero-duration">Duration: <?= e($durationText) ?></p>
        </div>

        <div class="hero-price">
          <strong class="price-amount"><?= e($displayPrice) ?> PHP</strong>
          <span class="price-unit">per person</span>
        </div>
      </section>

      <nav class="sub-nav" aria-label="Liyue page sections">
        <a href="#stops">YOUR STOPS</a>
        <a href="#experiences">FEATURED EXPERIENCES</a>
        <a href="#package">PACKAGE DETAILS</a>
        <a href="#faqs">FAQs</a>
      </nav>

      <section class="about-section">
        <div class="about-container">
          <div class="about-text">
            <h2>ABOUT LIYUE</h2>
            <p>
              Liyue, known as the Nation of Contracts, is a breathtaking destination
              where towering mountains meet sparkling harbors. Renowned for its rich
              traditions, bustling markets, and stunning stone landscapes, it offers
              travelers a unique blend of cultural heritage and natural wonder. From
              scenic peaks to vibrant waterfront districts, every corner of Liyue
              tells a story shaped by history and prosperity.
            </p>
          </div>

          <div class="about-gallery">
            <figure class="photo-frame photo-back">
              <div class="photo-inner">
                <img src="images/about-liyue-1.jpg" alt="The shining heart of commerce where lantern-lit streets, bustling markets, and rich traditions come together." loading="lazy">
              </div>
            </figure>
            <figure class="photo-frame photo-front">
              <div class="photo-inner">
                <img src="images/about-liyue-2.jpg" alt="Towering stone peaks and colorful valleys create some of Teyvat's most breathtaking scenery" loading="lazy">
              </div>
            </figure>
          </div>
        </div>
      </section>

      <section class="enjoy-section">
        <!-- Decorative dashed travel path in background -->
        <svg class="trail-bg" viewBox="0 0 1200 760" fill="none" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
          <!-- Top-right looping trail -->
          <path d="M695 -10 C680 95, 760 155, 815 110 C855 75, 810 25, 785 75 C755 135, 835 190, 960 165 C1075 140, 1130 55, 1215 70"
              stroke="rgba(255, 255, 255, 0.65)" stroke-width="3.5" stroke-dasharray="11 11" stroke-linecap="round" />
          <!-- Bottom-left looping trail -->
          <path d="M-15 445 C75 405, 145 480, 105 535 C75 575, 25 535, 55 495 C90 450, 175 565, 235 515 C285 470, 225 385, 290 385 C340 385, 345 460, 325 510"
              stroke="rgba(255, 255, 255, 0.65)" stroke-width="3.5" stroke-dasharray="11 11" stroke-linecap="round" />
          <!-- Bottom-right looping trail -->
          <path d="M980 615 C1045 605, 1065 695, 1125 680 C1175 665, 1150 560, 1215 575"
              stroke="rgba(255, 255, 255, 0.65)" stroke-width="3.5" stroke-dasharray="11 11" stroke-linecap="round" />
        </svg>

        <div class="enjoy-container">
          <h2 class="enjoy-title">You’ll enjoy this trip if...</h2>

          <div class="enjoy-grid">
            <!-- Card 1 -->
            <article class="note-card card-1">
              <span class="tape" aria-hidden="true"></span>
              <img src="images/fluent--food-16-regular.svg" class="note-icon" alt="" aria-hidden="true">
              <p>
                <strong>You love discovering local cuisine</strong> and want to experience
                everything from bustling street food stalls to elegant harbor-side dining.
              </p>
            </article>

            <!-- Card 2 -->
            <article class="note-card card-2">
              <span class="tape" aria-hidden="true"></span>
              <img src="images/coolicons--mountain-sharp.svg" class="note-icon" alt="" aria-hidden="true">
              <p>
                <strong>You are drawn to dramatic mountain landscapes, towering stone peaks,</strong>
                and some of the most breathtaking natural views in Teyvat.
              </p>
            </article>

            <!-- Card 3 -->
            <article class="note-card card-3">
              <span class="tape" aria-hidden="true"></span>
              <img src="images/uix-sharp--drum-festival.svg" class="note-icon" alt="" aria-hidden="true">
              <p>
                <strong>You enjoy rich traditions and cultural festivals</strong> that bring
                centuries of history and folklore to life.
              </p>
            </article>

            <!-- Card 4 -->
            <article class="note-card card-4">
              <span class="tape" aria-hidden="true"></span>
              <img src="images/uix-sharp--festival-crowd.svg" class="note-icon" alt="" aria-hidden="true">
              <p>
                <strong>You love exploring vibrant markets</strong> filled with
                handcrafted goods, rare treasures, and unique regional specialties.
              </p>
            </article>

            <!-- Card 5 -->
            <article class="note-card card-5">
              <span class="tape" aria-hidden="true"></span>
              <img src="images/flowbite--camera-photo-outline.svg" class="note-icon" alt="" aria-hidden="true">
              <p>
                <strong>You never stop taking photos</strong> because every lantern-lit
                harbor, mountain path, and scenic overlook looks like a masterpiece.
              </p>
            </article>
          </div>
        </div>
      </section>

      <section id="stops" class="stops-section">
        <header class="stops-header">
          <h2>YOUR STOPS</h2>
          <p>A closer look at the destinations waiting for you on this expedition.</p>
        </header>

        <div class="stops-list">
          <!-- Stop 1: Liyue Harbor -->
          <article class="stop-row">
            <div class="stop-media">
              <img src="images/liyue-harbor.png" alt="Vibrant harbor scene in Liyue with traditional boats and architecture" loading="lazy">
            </div>
            <div class="stop-text">
              <h3>LIYUE HARBOR</h3>
              <p>
                Liyue Harbor is a lively seaport where merchant ships, lantern-lit
                streets, and layered stone architecture meet the golden sea. Explore
                bustling docks and the hillside shops of Feiyun Slope, sample regional
                cuisine, and watch traditional boats pass beneath the harbor's dramatic
                cliffs. At sunset, the waterfront glows across the harbor, creating one
                of Liyue's most memorable views.
              </p>
            </div>
          </article>

          <!-- Stop 2: Mt. Aocang -->
          <article class="stop-row">
            <div class="stop-media">
              <img src="images/mt.aocang.png" alt="Majestic mountain peak of Mt. Aocang" loading="lazy">
            </div>
            <div class="stop-text">
              <h3>MT. AOCANG</h3>
              <p>
                Climb the majestic peak of Mt. Aocang for panoramic views of the surrounding landscape.
                This challenging hike rewards adventurers with breathtaking vistas of the sea, distant
                mountains, and the vibrant city of Liyue below. The trail winds through dense
                forests and open meadows, offering a diverse range of flora and fauna to observe
                along the way. Many travelers find the journey as rewarding as the summit itself.
              </p>
            </div>
          </article>

          <!-- Stop 3: Wangshu Inn -->
          <article class="stop-row">
            <div class="stop-media">
              <img src="images/wangshu-inn.webp" alt="Traditional Liyue inn with beautiful garden setting" loading="lazy">
            </div>
            <div class="stop-text">
              <h3>WANGSHU INN</h3>
              <p>
                Nestled in the heart of Liyue, Wangshu Inn offers a unique blend of traditional
                architecture and modern comfort. Surrounded by lush gardens and traditional teahouses,
                this inn provides a tranquil retreat for travelers seeking to immerse themselves in the
                local culture. Enjoy the warm hospitality and delicious regional cuisine while taking in
                the serene beauty of your surroundings.
              </p>
            </div>
          </article>
        </div>
      </section>

      <section class="package-section">
        <div class="package-container">
          <!-- Inclusions & Exclusions Postage-Stamp Cards -->
          <div id="experiences" class="stamp-grid">
            <article class="stamp-card">
              <h2>INCLUSIONS</h2>
              <ul>
                <li>
                  4 days / 3 nights standard inn accommodation in Liyue Harbor with daily breakfast
                </li>
                <li>
                  Guided walking and boat tours to Liyue Harbor, Mt. Aocang, and Wangshu Inn
                </li>
                <li>
                  Welcome traditional Liyue culinary tasting banquet
                </li>
                <li>
                  Regional travel permits and licensed Liyue Harbor branch tour guide
                </li>
              </ul>
            </article>

            <article class="stamp-card">
              <h2>EXCLUSIONS</h2>
              <ul>
                <li>
                  Cross-border transit to and from Liyue Harbor
                </li>
                <li>
                  Lunches, dinners, and specialty beverages not listed in the itinerary
                </li>
                <li>
                  Personal souvenirs, Jade Chamber(floating palace) private viewing fees, and travel insurance
                  (required)
                </li>
              </ul>
            </article>
          </div>

          <!-- Sample Itinerary -->
          <div class="itinerary-block">
            <h2 class="itinerary-title">SAMPLE ITINERARY</h2>

            <div class="itinerary-grid">
              <article class="itinerary-item day-1">
                <h3>DAY 1 - Arrival &amp; Liyue Harbor Promenade</h3>
                <p>
                  Check-in at Liyue Harbor Branch, orientation briefing, afternoon
                  walking tour of the commercial docks and Feiyun Slope, and welcome
                  culinary tasting banquet.
                </p>
              </article>

              <article class="itinerary-item day-2">
                <h3>DAY 2 - Ascent to Mt. Aocang</h3>
                <p>
                  Morning excursion into the karst mountain peaks of Mt. Aocang, guided
                  folklore tour of the adepti sanctuaries, and scenic valley viewpoints.
                </p>
              </article>

              <article class="itinerary-item day-3">
                <h3>DAY 3 - Dihua Marsh &amp; Wangshu Inn</h3>
                <p>
                  Morning boat ride across Dihua Marsh(wetland river valley), afternoon heritage tour and
                  observation deck visit at Wangshu Inn, and free evening at the inn's terrace.
                </p>
              </article>

              <article class="itinerary-item day-4">
                <h3>DAY 4 - Harbor Market &amp; Departure</h3>
                <p>
                  Breakfast at the inn, free morning for local jade and tea shopping at Liyue Harbor,
                  and checkout.
                </p>
              </article>
            </div>
          </div>
        </div>
      </section>

      <!-- Ready to Explore CTA Banner (Connected to Live Package Slots) -->
      <section id="package" class="booking-cta">
        <div class="booking-container">
          <h2 class="booking-title">READY TO EXPLORE LIYUE?</h2>

          <div class="booking-card">
            <div class="booking-details">
              <p>Base price: <span><?= e($displayPrice) ?> PHP per person</span></p>
              <p>Duration: <span><?= e($durationText) ?></span></p>
              <p>Package code: <span><?= e($packageCode) ?></span></p>
              <p>Available slots: <span><?= $slotsLeft > 0 ? "{$slotsLeft} slots left" : '0 slots (Sold Out)' ?></span></p>
            </div>

            <?php if ($slotsLeft > 0): ?>
              <a href="book.php?package=<?= urlencode($packageCode) ?>" class="btn-book-direct">BOOK NOW</a>
            <?php else: ?>
              <button type="button" class="btn-book-disabled" disabled>SOLD OUT (0 SLOTS)</button>
            <?php endif; ?>
          </div>
        </div>

        <!-- Torn paper edge transitioning into the navy FAQ section below -->
        <img src="images/torn-divider.webp" alt="" class="torn-divider" aria-hidden="true" loading="lazy">
      </section>

      <!-- Frequently Asked Questions Section -->
      <section id="faqs" class="faq-section">
        <div class="faq-container">
          <h2 class="faq-title">FREQUENTLY ASKED QUESTIONS</h2>

          <div class="faq-list">
            <details class="faq-item">
              <summary>
                <span>What should I wear for the Liyue tour?</span>
                <span class="faq-plus" aria-hidden="true">+</span>
              </summary>
              <div class="faq-answer">
                <p>
                  Breathable layers and sturdy, non-slip walking shoes are essential
                  for climbing stone stairways around Liyue Harbor and the misty mountain paths
                  of Mt. Aocang.
                </p>
              </div>
            </details>

            <details class="faq-item">
              <summary>
                <span>What should I bring with me?</span>
                <span class="faq-plus" aria-hidden="true">+</span>
              </summary>
              <div class="faq-answer">
                <p>
                  Bring your LIYU-02 booking code, valid travel ID, a light rain jacket for
                  mountain mist, a camera for karst viewpoints, and extra Mora (local currency)
                  for harbor tea and jade souvenirs.
                </p>
              </div>
            </details>

            <details class="faq-item">
              <summary>
                <span>Is the tour suitable for families and children?</span>
                <span class="faq-plus" aria-hidden="true">+</span>
              </summary>
              <div class="faq-answer">
                <p>
                  Yes, though families with young children or elderly guests should note
                  the stepped stone inclines at Mt. Aocang; our boat transfer across Dihua
                  Marsh (wetland river valley) offers a restful break.
                </p>
              </div>
            </details>

            <details class="faq-item">
              <summary>
                <span>How much walking is involved?</span>
                <span class="faq-plus" aria-hidden="true">+</span>
              </summary>
              <div class="faq-answer">
                <p>
                  Moderate to brisk walking (about 3 hours daily), including stepped stone trails
                  at Mt. Aocang and boardwalks around Wangshu Inn.
                </p>
              </div>
            </details>

            <details class="faq-item">
              <summary>
                <span>Can I explore on my own during the trip?</span>
                <span class="faq-plus" aria-hidden="true">+</span>
              </summary>
              <div class="faq-answer">
                <p>
                  Yes. You have free leisure time on Day 3 evening at Wangshu Inn's observation
                  terrace and Day 4 morning at Liyue Harbor’s commercial markets.
                </p>
              </div>
            </details>

            <details class="faq-item">
              <summary>
                <span>Are there any rules or protocols I should follow during the tour?</span>
                <span class="faq-plus" aria-hidden="true">+</span>
              </summary>
              <div class="faq-answer">
                <p>
                  Respect all written contracts and merchant stalls in Liyue Harbor, stay on marked
                  stone pathways around Mt. Aocang’s sanctuaries, and do not disturb wildlife in
                  Dihua Marsh (wetland river valley).
                </p>
              </div>
            </details>
          </div>
        </div>
      </section>
    </main>

    <footer class="site-footer">
      <div class="footer-container">
        <!-- Column 1: Brand & Contact Info -->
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

        <!-- Column 2: Destinations -->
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

        <!-- Column 3: Company Links & Social Media -->
        <div class="footer-social-col">
          <ul class="footer-primary-links">
            <li><a href="about.php">ABOUT US</a></li>
            <li><a href="bookings.php">MY BOOKINGS</a></li>
            <li><a href="about.php#contact">CONTACT</a></li>
          </ul>

          <div class="footer-connect">
            <h3>CONNECT WITH US</h3>
            <div class="social-icons">
              <!-- Facebook -->
              <a href="https://www.facebook.com/" target="_blank" rel="noopener noreferrer" aria-label="Teyvat Go on Facebook">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3v3h-3v6.95c5.05-.5 9-4.76 9-9.95z"/>
                </svg>
              </a>
              <!-- Instagram -->
              <a href="https://www.instagram.com/" target="_blank" rel="noopener noreferrer" aria-label="Teyvat Go on Instagram">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect>
                  <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path>
                  <line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line>
                </svg>
              </a>
              <!-- TikTok -->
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

  <script src="script.js?v=<?= filemtime('script.js') ?>"></script>

</body>
</html>