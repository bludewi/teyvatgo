/* ===========================
   SHARED VALIDATION HELPERS
   =========================== */

// Function 1: Validate that a person's name contains at least 2 letters and no numbers/symbols
function isValidPersonName(name) {
  return /^[A-Za-zÀ-ÿ\s'-]{2,}$/.test(name.trim());
}

// Function 2: Validate standard email format (example@gmail.com)
function isValidEmailFormat(email) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim());
}

// Function 3: Validate Philippine mobile number format (10 or 11 digits starting with 09)
function isValidPhoneNumber(phone) {
  return /^09\d{8,9}$/.test(phone.trim());
}

// Function 4: Check that a YYYY-MM-DD date string is today or a future date
function isTodayOrFutureDate(dateString) {
  if (!dateString) return false;
  const today = new Date();
  today.setHours(0, 0, 0, 0);

  const [year, month, day] = dateString.split('-').map(Number);
  const selectedDate = new Date(year, month - 1, day);
  return selectedDate >= today;
}

// Function 5: Apply error or valid border styling and error message to a form field
function setFieldValidationState(inputEl, errorEl, errorMessage) {
  if (!inputEl || !errorEl) return;

  if (errorMessage) {
    errorEl.textContent = errorMessage;
    inputEl.classList.add('input-invalid');
    inputEl.classList.remove('input-valid');
  } else {
    errorEl.textContent = '';
    inputEl.classList.remove('input-invalid');
    inputEl.classList.add('input-valid');
  }
}

/* ===========================
   ABOUT US: PACKAGE CAROUSEL
   =========================== */

const tripCard = document.getElementById('trip-card');

if (tripCard) {
  const trips = [
    {
      nation: 'mondstadt',
      code: 'MOND-01',
      heading: 'Mondstadt / MOND-01',
      price: '12,500 PHP per person',
      duration: '3 days / 2 nights',
      stops: 'Cider Lake, Windrise, Cathedral',
      image: 'images/mondstadt-hero.webp',
      alt: 'View of Mondstadt City across Cider Lake',
      link: 'mondstadt.php'
    },
    {
      nation: 'liyue',
      code: 'LIYUE-02',
      heading: 'Liyue / LIYUE-02',
      price: '15,000 PHP per person',
      duration: '4 days / 3 nights',
      stops: 'Liyue Harbor, Mt. Aocang, Wangshu Inn',
      image: 'images/liyue-hero.jpg',
      alt: 'Golden lanterns and cliffs of Liyue Harbor',
      link: 'liyue.php'
    },
    {
      nation: 'inazuma',
      code: 'INAZ-03',
      heading: 'Inazuma / INAZ-03',
      price: '18,000 PHP per person',
      duration: '4 days / 3 nights',
      stops: 'Nakurami Grand Shrine, Ritou Trading Port, Tenshukaku',
      image: 'images/hero-inazuma.webp',
      alt: 'Sacred Sakura and purple torii gates in Inazuma',
      link: 'inazuma.php'
    },
    {
      nation: 'sumeru',
      code: 'SUME-04',
      heading: 'Sumeru / SUME-04',
      price: '14,000 PHP per person',
      duration: '3 days / 3 nights',
      stops: 'Sumeru City Academy, Gandharva Village, Caravan Ribat',
      image: 'images/hero-sumeru.webp',
      alt: 'Giant treehouse architecture of Sumeru City',
      link: 'sumeru.php'
    },
    {
      nation: 'fontaine',
      code: 'FONT-05',
      heading: 'Fontaine / FONT-05',
      price: '20,000 PHP per person',
      duration: '5 days / 4 nights',
      stops: 'Court of Fontaine, Opera Epiclese, Lucine Fountain',
      image: 'images/hero-fontaine.webp',
      alt: 'Elegant waterways and architecture of Fontaine',
      link: 'fontaine.php'
    },
    {
      nation: 'natlan',
      code: 'NATL-06',
      heading: 'Natlan / NATL-06',
      price: '16,500 PHP per person',
      duration: '4 days / 3 nights',
      stops: 'Tepecac Stadium, Children of the Echoes Canyon, People of the Springs',
      image: 'images/hero-natlan.webp',
      alt: 'Vibrant canyons and hot springs of Natlan',
      link: 'natlan.php'
    },
    {
      nation: 'snezhnaya',
      code: 'SNEZ-07',
      heading: 'Snezhnaya / SNEZ-07',
      price: '22,000 PHP per person',
      duration: '5 days / 4 nights',
      stops: 'Zapolyarny Palace Outskirts, Frost-bound Valleys, Glacial Outposts',
      image: 'images/hero-snezhnaya.png',
      alt: 'Snow-covered palaces and northern lights of Snezhnaya',
      link: 'snezhnaya.php'
    }
  ];

  let currentIndex = 0;

  const tripImg = document.getElementById('trip-img');
  const tripHeading = document.getElementById('trip-heading');
  const tripPrice = document.getElementById('trip-price');
  const tripDuration = document.getElementById('trip-duration');
  const tripStops = document.getElementById('trip-stops');
  const tripViewBtn = document.getElementById('trip-view-btn');
  const tripBookBtn = document.getElementById('trip-book-btn');
  const tripCarousel = document.querySelector('.trip-carousel');
  const tripGrid = document.getElementById('trip-grid');
  const tripDotsContainer = document.getElementById('trip-dots');
  const prevBtn = document.getElementById('prev-trip');
  const nextBtn = document.getElementById('next-trip');
  const dots = document.querySelectorAll('.trip-dot');
  const filterPills = document.querySelectorAll('.filter-pill');

  // Function 6: Update the visible package card content and active pagination dot
  function renderTrip(index) {
    currentIndex = (index + trips.length) % trips.length;
    const trip = trips[currentIndex];

    tripImg.src = trip.image;
    tripImg.alt = trip.alt;
    tripHeading.textContent = trip.heading;
    tripPrice.textContent = trip.price;
    tripDuration.textContent = trip.duration;
    tripStops.textContent = trip.stops;
    tripViewBtn.href = trip.link;
    tripBookBtn.href = `booking-journey.php?package=${encodeURIComponent(trip.code)}`;

    // Function 7: Highlight the pagination dot matching the active trip index
    dots.forEach(function updateDotState(dot, i) {
      dot.classList.toggle('active', i === currentIndex);
    });
  }

  function createTripCard(trip) {
    const card = document.createElement('article');
    card.className = 'trip-card';

    const media = document.createElement('div');
    media.className = 'trip-media';

    const image = document.createElement('img');
    image.src = trip.image;
    image.alt = trip.alt;
    image.loading = 'lazy';
    media.appendChild(image);

    const info = document.createElement('div');
    info.className = 'trip-info';

    const heading = document.createElement('h3');
    heading.textContent = trip.heading;
    info.appendChild(heading);

    const specs = document.createElement('div');
    specs.className = 'trip-specs';
    [
      ['Base price:', trip.price],
      ['Duration:', trip.duration],
      ['Stops:', trip.stops]
    ].forEach(function appendTripSpec(spec) {
      const paragraph = document.createElement('p');
      const label = document.createElement('strong');
      label.textContent = `${spec[0]} `;
      const value = document.createElement('span');
      value.textContent = spec[1];
      paragraph.append(label, value);
      specs.appendChild(paragraph);
    });
    info.appendChild(specs);

    const actions = document.createElement('div');
    actions.className = 'trip-actions';
    const viewLink = document.createElement('a');
    viewLink.className = 'btn-trip-view';
    viewLink.href = trip.link;
    viewLink.textContent = 'View More';
    const bookLink = document.createElement('a');
    bookLink.className = 'btn-trip-book';
    bookLink.href = `booking-journey.php?package=${encodeURIComponent(trip.code)}`;
    bookLink.textContent = 'Book Now';
    actions.append(viewLink, bookLink);
    info.appendChild(actions);

    card.append(media, info);
    return card;
  }

  function showAllTrips() {
    tripGrid.replaceChildren();
    trips.forEach(function appendTrip(trip) {
      tripGrid.appendChild(createTripCard(trip));
    });
    tripCarousel.hidden = true;
    tripDotsContainer.hidden = true;
    tripGrid.hidden = false;
  }

  function showTrip(index) {
    tripGrid.hidden = true;
    tripCarousel.hidden = false;
    tripDotsContainer.hidden = false;
    renderTrip(index);
  }

  // Function 8: Move to the previous package in the carousel
  function showPrevTrip() {
    renderTrip(currentIndex - 1);
  }

  // Function 9: Move to the next package in the carousel
  function showNextTrip() {
    renderTrip(currentIndex + 1);
  }

  // Function 10: Navigate directly to the slide corresponding to a clicked pagination dot
  function handleDotClick(event) {
    const targetIndex = Number(event.currentTarget.dataset.index);
    renderTrip(targetIndex);
  }

  // Function 11: Filter packages when a nation pill button is clicked
  function filterTripsByNation(event) {
    const clickedPill = event.currentTarget;

    // Function 12: Remove active highlight from all nation filter pills
    filterPills.forEach(function clearPillActive(btn) {
      btn.classList.remove('active');
    });
    clickedPill.classList.add('active');

    const nation = clickedPill.dataset.filter;
    if (nation === 'all') {
      showAllTrips();
      return;
    }

    // Function 13: Locate the trip object matching the selected nation filter
    const matchedIndex = trips.findIndex(function matchNation(t) {
      return t.nation === nation;
    });

    if (matchedIndex !== -1) {
      showTrip(matchedIndex);
    }
  }

  prevBtn.addEventListener('click', showPrevTrip);
  nextBtn.addEventListener('click', showNextTrip);

  // Function 14: Attach click listener to each pagination dot
  dots.forEach(function bindDotListener(dot) {
    dot.addEventListener('click', handleDotClick);
  });

  // Function 15: Attach click listener to each nation filter pill
  filterPills.forEach(function bindPillListener(pill) {
    pill.addEventListener('click', filterTripsByNation);
  });

  showAllTrips();
}

/* ===========================
   ABOUT US: POLAROID HOVER
   =========================== */

const journeyFrames = document.querySelectorAll('.journey-frame');

// Function 16: Straighten and bring hovered Polaroid frame to the foreground
function highlightJourneyFrame(event) {
  const frame = event.currentTarget;
  frame.style.transform = 'rotate(0deg) scale(1.04)';
  frame.style.zIndex = '10';
  frame.style.transition = 'transform 0.25s ease';
}

// Function 17: Restore default Polaroid tilt when the cursor leaves
function resetJourneyFrame(event) {
  const frame = event.currentTarget;
  frame.style.transform = '';
  frame.style.zIndex = '';
}

// Function 18: Bind mouseover and mouseout events to each Polaroid frame
journeyFrames.forEach(function bindFrameHover(frame) {
  frame.addEventListener('mouseover', highlightJourneyFrame);
  frame.addEventListener('mouseout', resetJourneyFrame);
});

/* ===========================
   ABOUT US: INQUIRY FORM
   =========================== */

const contactForm = document.querySelector('.contact-form');
const inquirySuccessModal = document.querySelector('.inquiry-success-modal');

if (inquirySuccessModal) {
  const closeInquirySuccess = inquirySuccessModal.querySelector('.inquiry-success-close');

  function dismissInquirySuccess() {
    inquirySuccessModal.hidden = true;
    document.documentElement.classList.remove('modal-open');
    document.body.classList.remove('modal-open');
  }

  document.documentElement.classList.add('modal-open');
  document.body.classList.add('modal-open');
  closeInquirySuccess.addEventListener('click', dismissInquirySuccess);
  closeInquirySuccess.focus();
  document.addEventListener('keydown', function handleInquirySuccessEscape(event) {
    if (event.key === 'Escape') {
      dismissInquirySuccess();
    }
  });
}

if (contactForm) {
  const firstNameInput = document.getElementById('first-name');
  const lastNameInput = document.getElementById('last-name');
  const emailInput = document.getElementById('email');
  const subjectInput = document.getElementById('subject');
  const commentsInput = document.getElementById('comments');

  // Function 19: Create and insert an error message element below an inquiry input
  function attachErrorElement(inputEl) {
    const err = document.createElement('small');
    err.className = 'field-error';
    inputEl.insertAdjacentElement('afterend', err);
    return err;
  }

  const firstNameError = attachErrorElement(firstNameInput);
  const lastNameError = attachErrorElement(lastNameInput);
  const emailError = attachErrorElement(emailInput);
  const subjectError = attachErrorElement(subjectInput);
  const commentsError = attachErrorElement(commentsInput);

  const formFeedback = document.createElement('p');
  formFeedback.style.marginTop = '16px';
  formFeedback.style.fontWeight = '700';
  formFeedback.style.textAlign = 'center';
  formFeedback.style.color = '#c7f8b6';
  contactForm.appendChild(formFeedback);

  // Function 20: Validate all inquiry form fields and return true only when all pass
  function validateInquiryForm() {
    let isFormValid = true;

    if (!isValidPersonName(firstNameInput.value)) {
      setFieldValidationState(firstNameInput, firstNameError, 'Enter a valid first name (letters only, min. 2 characters).');
      isFormValid = false;
    } else {
      setFieldValidationState(firstNameInput, firstNameError, '');
    }

    if (!isValidPersonName(lastNameInput.value)) {
      setFieldValidationState(lastNameInput, lastNameError, 'Enter a valid last name (letters only, min. 2 characters).');
      isFormValid = false;
    } else {
      setFieldValidationState(lastNameInput, lastNameError, '');
    }

    if (!isValidEmailFormat(emailInput.value)) {
      setFieldValidationState(emailInput, emailError, 'Please enter a valid email (e.g., example@gmail.com).');
      isFormValid = false;
    } else {
      setFieldValidationState(emailInput, emailError, '');
    }

    if (subjectInput.value.trim().length < 3) {
      setFieldValidationState(subjectInput, subjectError, 'Please enter a subject (at least 3 characters).');
      isFormValid = false;
    } else {
      setFieldValidationState(subjectInput, subjectError, '');
    }

    if (commentsInput.value.trim().length < 10) {
      setFieldValidationState(commentsInput, commentsError, 'Please enter at least 10 characters for your question.');
      isFormValid = false;
    } else {
      setFieldValidationState(commentsInput, commentsError, '');
    }

    return isFormValid;
  }

  // Function 21: Block invalid inquiry submissions or allow valid data to submit to inquire.php
  function handleContactSubmit(event) {
    if (!validateInquiryForm()) {
      event.preventDefault();
      formFeedback.textContent = 'Please fix the highlighted errors above before submitting.';
      formFeedback.style.color = '#ffd4d4';
    }
  }

  emailInput.addEventListener('change', validateInquiryForm);
  contactForm.addEventListener('submit', handleContactSubmit);
}

/* ===========================
   BOOKINGS: RESERVATION MODAL
   =========================== */

const reservationSuccessModal = document.querySelector('.reservation-success-modal');

if (reservationSuccessModal) {
  const closeReservationSuccess = reservationSuccessModal.querySelector('.reservation-success-close');

  function dismissReservationSuccess() {
    reservationSuccessModal.hidden = true;
    document.documentElement.classList.remove('modal-open');
    document.body.classList.remove('modal-open');
  }

  document.documentElement.classList.add('modal-open');
  document.body.classList.add('modal-open');
  closeReservationSuccess.addEventListener('click', dismissReservationSuccess);
  closeReservationSuccess.focus();
  document.addEventListener('keydown', function handleReservationSuccessEscape(event) {
    if (event.key === 'Escape') {
      dismissReservationSuccess();
    }
  });
}

const bookingStatusFilters = document.querySelectorAll('[data-booking-filter]');

if (bookingStatusFilters.length > 0) {
  const bookingCards = document.querySelectorAll('[data-booking-status]');
  const emptyState = document.querySelector('[data-booking-empty]');
  const emptyMessage = emptyState.querySelector('[data-booking-empty-message]');
  const emptyMessages = {
    upcoming: 'No trips booked yet. Once you make a booking, your upcoming adventures will appear here.',
    past: 'You do not have any past trips yet.',
    cancelled: 'You do not have any cancelled trips.'
  };

  function showBookingStatus(status) {
    let hasBookings = false;

    bookingCards.forEach(function filterBookingCard(card) {
      const isVisible = card.dataset.bookingStatus === status;
      card.hidden = !isVisible;
      hasBookings = hasBookings || isVisible;
    });

    emptyState.hidden = hasBookings;
    emptyMessage.textContent = emptyMessages[status];
    bookingStatusFilters.forEach(function setActiveFilter(filter) {
      const isActive = filter.dataset.bookingFilter === status;
      filter.classList.toggle('active', isActive);
      filter.setAttribute('aria-pressed', String(isActive));
    });
  }

  bookingStatusFilters.forEach(function bindBookingStatusFilter(filter) {
    filter.addEventListener('click', function handleBookingStatusFilter() {
      showBookingStatus(filter.dataset.bookingFilter);
    });
  });

  showBookingStatus('upcoming');
}

const headerWrapper = document.querySelector('.header-wrapper');
if (headerWrapper && 'ResizeObserver' in window) {
  const syncNavbarHeight = () => {
    document.documentElement.style.setProperty(
      '--navbar-height',
      `${Math.ceil(headerWrapper.getBoundingClientRect().height)}px`
    );
  };
  syncNavbarHeight();
  new ResizeObserver(syncNavbarHeight).observe(headerWrapper);
}

/* ===========================
   PROFILE MENU: WELCOME ALERT
   =========================== */

(function () {
  function showWelcomeMessage() {
    const welcomeEl = document.querySelector('[data-welcome-message]');
    if (!welcomeEl) return;

    const message = welcomeEl.dataset.welcomeMessage;
    welcomeEl.remove();
    if (message) {
      alert(message);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', showWelcomeMessage);
  } else {
    showWelcomeMessage();
  }
}());

/* ===========================
   BOOKING JOURNEY: ESTIMATOR
   =========================== */

(function () {
  const form = document.getElementById('booking-trip-form');
  if (!form) return;

  const travelerInput = document.getElementById('traveler-count');
  const basePrice = Number(form.dataset.basePrice);
  const maxTravelers = Number(travelerInput.max);
  const addonInputs = Array.from(form.querySelectorAll('[data-addon-price]'));
  const addonLines = document.getElementById('booking-addon-lines');
  const baseTotal = document.getElementById('booking-base-total');
  const estimatedTotal = document.getElementById('booking-estimated-total');
  const numberFormat = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 0 });

  function updateEstimate() {
    const parsedTravelers = Number.parseInt(travelerInput.value, 10);
    const travelers = Number.isInteger(parsedTravelers)
      ? Math.min(maxTravelers, Math.max(1, parsedTravelers))
      : 1;
    const selectedAddons = addonInputs.filter(function (input) {
      return input.checked;
    });
    const packageTotal = basePrice * travelers;
    const addonTotal = selectedAddons.reduce(function (total, input) {
      return total + Number(input.dataset.addonPrice) * travelers;
    }, 0);

    baseTotal.textContent = numberFormat.format(packageTotal) + ' PHP';
    estimatedTotal.textContent = numberFormat.format(packageTotal + addonTotal) + ' PHP';
    addonLines.replaceChildren();

    if (selectedAddons.length === 0) {
      const row = document.createElement('div');
      const label = document.createElement('span');
      const amount = document.createElement('span');
      row.className = 'booking-price-line';
      label.textContent = 'Optional add-ons';
      amount.textContent = '₱0';
      row.append(label, amount);
      addonLines.appendChild(row);
    } else {
      selectedAddons.forEach(function (input) {
        const row = document.createElement('div');
        const label = document.createElement('span');
        const amount = document.createElement('span');
        row.className = 'booking-price-line';
        label.textContent = input.dataset.addonLabel;
        amount.textContent = numberFormat.format(Number(input.dataset.addonPrice) * travelers) + ' PHP';
        row.append(label, amount);
        addonLines.appendChild(row);
      });
    }

    form.querySelector('[data-traveler-adjust="-1"]').disabled = travelers <= 1;
    form.querySelector('[data-traveler-adjust="1"]').disabled = travelers >= maxTravelers;
  }

  form.querySelectorAll('[data-traveler-adjust]').forEach(function (button) {
    button.addEventListener('click', function () {
      const current = Number.parseInt(travelerInput.value, 10) || 1;
      const adjustment = Number(button.dataset.travelerAdjust);
      travelerInput.value = String(Math.min(maxTravelers, Math.max(1, current + adjustment)));
      updateEstimate();
    });
  });

  travelerInput.addEventListener('input', updateEstimate);
  addonInputs.forEach(function (input) {
    input.addEventListener('change', updateEstimate);
  });
  updateEstimate();
}());

/* ===========================
   BOOKING JOURNEY: VALIDATION
   =========================== */

(function () {
  const form = document.querySelector('.booking-form-panel form');
  if (!form) return;

  const requiredFields = Array.from(form.querySelectorAll('[required]'));
  let hasSubmitted = false;

  function getErrorTarget(field) {
    if (field.type === 'checkbox') {
      return field.closest('.booking-terms') || field;
    }
    return field.closest('.booking-traveler-control') || field;
  }

  function isFieldValid(field) {
    if (field.disabled) return true;
    if (field.type === 'checkbox') return field.checked;
    if (field.value.trim() === '') return false;
    return field.checkValidity();
  }

  function setFieldState(field, valid) {
    const target = getErrorTarget(field);
    target.classList.toggle('is-invalid', !valid);
    field.setAttribute('aria-invalid', valid ? 'false' : 'true');
  }

  function showSummaryError(message) {
    let banner = form.querySelector('.booking-client-error');
    if (!message) {
      if (banner) banner.remove();
      return;
    }
    if (!banner) {
      banner = document.createElement('p');
      banner.className = 'booking-client-error';
      banner.setAttribute('role', 'alert');

      const travelDateInput = form.querySelector('#travel-date');
      if (travelDateInput) {
        travelDateInput.insertAdjacentElement('afterend', banner);
      } else {
        form.prepend(banner);
      }
    }
    banner.textContent = message;
  }

  form.addEventListener('submit', function (event) {
    hasSubmitted = true;
    const invalidFields = [];
    let hasEmpty = false;
    let hasFormatIssue = false;

    requiredFields.forEach(function (field) {
      const valid = isFieldValid(field);
      setFieldState(field, valid);
      if (!valid) {
        invalidFields.push(field);
        const isEmpty = field.type === 'checkbox'
          ? !field.checked
          : field.value.trim() === '';
        if (isEmpty) {
          hasEmpty = true;
        } else {
          hasFormatIssue = true;
        }
      }
    });

    if (invalidFields.length > 0) {
      event.preventDefault();
      if (hasEmpty && !hasFormatIssue) {
        showSummaryError('Please fill out all required fields highlighted in red.');
      } else {
        showSummaryError('Please complete or fix all required fields highlighted in red.');
      }
      getErrorTarget(invalidFields[0]).scrollIntoView({
        behavior: 'smooth',
        block: 'center'
      });
    } else {
      showSummaryError('');
    }
  });

  function recheckField(field) {
    if (!hasSubmitted) return;
    setFieldState(field, isFieldValid(field));
    if (requiredFields.every(isFieldValid)) {
      showSummaryError('');
    }
  }

  requiredFields.forEach(function (field) {
    field.addEventListener('input', function () { recheckField(field); });
    field.addEventListener('change', function () { recheckField(field); });
  });

  form.querySelectorAll('[data-traveler-adjust]').forEach(function (button) {
    button.addEventListener('click', function () {
      const travelerInput = document.getElementById('traveler-count');
      if (travelerInput) recheckField(travelerInput);
    });
  });
}());

/* ===========================
   BOOKINGS: COUNTDOWN & CONFIRM
   =========================== */

(function () {
  const countdowns = Array.from(document.querySelectorAll('[data-seconds-remaining]'));
  if (countdowns.length === 0) return;

  const startMs = Date.now();
  const items = countdowns.map(function (el) {
    return {
      el: el,
      initialSeconds: Math.max(0, Number.parseInt(el.dataset.secondsRemaining, 10) || 0)
    };
  });

  function formatDuration(totalSeconds) {
    const hours = Math.floor(totalSeconds / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;
    return [hours, minutes, seconds].map(function (n) {
      return String(n).padStart(2, '0');
    }).join(':');
  }

  function tick() {
    const elapsedSeconds = Math.floor((Date.now() - startMs) / 1000);
    let anyActive = false;

    items.forEach(function (item) {
      const remaining = Math.max(0, item.initialSeconds - elapsedSeconds);
      if (remaining === 0) {
        item.el.textContent = 'Deadline passed — refresh to update';
        item.el.classList.add('is-urgent');
      } else {
        anyActive = true;
        item.el.textContent = formatDuration(remaining) + ' left';
        item.el.classList.toggle('is-urgent', remaining < 3600);
      }
    });

    if (!anyActive) {
      window.clearInterval(timerId);
    }
  }

  tick();
  const timerId = window.setInterval(tick, 1000);
}());

(function () {
  document.querySelectorAll('form[data-confirm-message]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      const message = form.dataset.confirmMessage;
      if (message && !window.confirm(message)) {
        event.preventDefault();
      }
    });
  });
}());

/* ===========================
   BOOKING JOURNEY: STOP GALLERY & ZOOM LIGHTBOX
   =========================== */

(function () {
  const card = document.querySelector('[data-stops-gallery]');
  if (!card) return;

  let slides = [];
  try {
    slides = JSON.parse(card.dataset.stopsGallery || '[]');
  } catch (error) {
    return;
  }
  if (!Array.isArray(slides) || slides.length === 0) return;

  const carousel = card.querySelector('.booking-media-carousel');
  const cardImg = card.querySelector('[data-stop-image]');
  const captionEl = card.querySelector('[data-stop-caption]');
  const counterEl = card.querySelector('[data-stop-counter]');
  const prevBtn = card.querySelector('[data-stop-prev]');
  const nextBtn = card.querySelector('[data-stop-next]');
  const zoomBtn = card.querySelector('[data-stop-zoom]');

  const lightbox = document.getElementById('booking-image-lightbox');
  const lightboxStage = document.getElementById('booking-lightbox-stage');
  const lightboxImg = document.getElementById('booking-lightbox-img');
  const lightboxCaption = document.getElementById('booking-lightbox-caption');
  const lightboxCounter = document.getElementById('booking-lightbox-counter');
  const lightboxPrev = lightbox ? lightbox.querySelector('[data-lightbox-prev]') : null;
  const lightboxNext = lightbox ? lightbox.querySelector('[data-lightbox-next]') : null;
  const lightboxClose = lightbox ? lightbox.querySelector('[data-lightbox-close]') : null;

  let currentIndex = 0;

  function resetZoom() {
    if (!lightboxImg || !lightboxStage) return;
    lightboxImg.classList.remove('is-zoomed');
    lightboxStage.classList.remove('is-zoomed');
    lightboxStage.scrollTop = 0;
    lightboxStage.scrollLeft = 0;
  }

  function renderSlide(index) {
    currentIndex = (index + slides.length) % slides.length;
    const slide = slides[currentIndex];
    const counterText = (currentIndex + 1) + ' / ' + slides.length;

    if (cardImg) {
      cardImg.src = slide.image;
      cardImg.alt = slide.alt || slide.label;
    }
    if (captionEl) captionEl.textContent = slide.label;
    if (counterEl) counterEl.textContent = counterText;
    if (zoomBtn) zoomBtn.setAttribute('aria-label', 'Zoom in on ' + slide.label);

    if (lightboxImg) {
      lightboxImg.src = slide.image;
      lightboxImg.alt = slide.alt || slide.label;
    }
    if (lightboxCaption) lightboxCaption.textContent = slide.label;
    if (lightboxCounter) lightboxCounter.textContent = counterText;

    resetZoom();
  }

  function openLightbox() {
    if (!lightbox || !lightboxImg) return;
    renderSlide(currentIndex);
    lightbox.hidden = false;
    document.body.classList.add('is-lightbox-open');
    if (lightboxClose) lightboxClose.focus();
  }

  function closeLightbox() {
    if (!lightbox || lightbox.hidden) return;
    resetZoom();
    lightbox.hidden = true;
    document.body.classList.remove('is-lightbox-open');
    if (zoomBtn) zoomBtn.focus();
  }

  if (slides.length <= 1) {
    if (prevBtn) prevBtn.hidden = true;
    if (nextBtn) nextBtn.hidden = true;
    if (lightboxPrev) lightboxPrev.hidden = true;
    if (lightboxNext) lightboxNext.hidden = true;
  }

  if (prevBtn) {
    prevBtn.addEventListener('click', function () {
      renderSlide(currentIndex - 1);
    });
  }
  if (nextBtn) {
    nextBtn.addEventListener('click', function () {
      renderSlide(currentIndex + 1);
    });
  }
  if (zoomBtn) {
    zoomBtn.addEventListener('click', openLightbox);
  }

  if (carousel) {
    carousel.addEventListener('keydown', function (event) {
      if (lightbox && !lightbox.hidden) return;
      if (event.key === 'ArrowLeft') {
        event.preventDefault();
        renderSlide(currentIndex - 1);
      } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        renderSlide(currentIndex + 1);
      }
    });
  }

  if (lightboxPrev) {
    lightboxPrev.addEventListener('click', function () {
      renderSlide(currentIndex - 1);
    });
  }
  if (lightboxNext) {
    lightboxNext.addEventListener('click', function () {
      renderSlide(currentIndex + 1);
    });
  }
  if (lightboxClose) {
    lightboxClose.addEventListener('click', closeLightbox);
  }
  if (lightboxImg) {
    lightboxImg.addEventListener('click', function (event) {
      event.stopPropagation();
      const zoomed = lightboxImg.classList.toggle('is-zoomed');
      if (lightboxStage) {
        lightboxStage.classList.toggle('is-zoomed', zoomed);
        if (!zoomed) {
          lightboxStage.scrollTop = 0;
          lightboxStage.scrollLeft = 0;
        }
      }
    });
  }
  if (lightbox) {
    lightbox.addEventListener('click', function (event) {
      if (event.target === lightbox || event.target === lightboxStage) {
        closeLightbox();
      }
    });
  }

  document.addEventListener('keydown', function (event) {
    if (!lightbox || lightbox.hidden) return;
    if (event.key === 'Escape') {
      closeLightbox();
    } else if (event.key === 'ArrowLeft') {
      renderSlide(currentIndex - 1);
    } else if (event.key === 'ArrowRight') {
      renderSlide(currentIndex + 1);
    }
  });

  renderSlide(0);
}());