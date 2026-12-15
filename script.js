/* ===========================
   SHARED VALIDATION HELPERS
   =========================== */

function containsMarkupOrScript(value) {
  return /<\s*\/?\s*[a-zA-Z!\/]|javascript\s*:|data\s*:|on[a-z]+\s*=/i.test(value);
}

function isValidPersonName(name) {
  const trimmed = name.trim();
  return !containsMarkupOrScript(trimmed) && /^[A-Za-zÀ-ÿ\s'.-]{2,}$/.test(trimmed);
}

function isValidEmailFormat(email) {
  const trimmed = email.trim();
  return !containsMarkupOrScript(trimmed) && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed);
}

function isValidPhoneNumber(phone) {
  return /^09\d{8,9}$/.test(phone.trim());
}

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
  const defaultTrips = [
    { nation: 'mondstadt', package_code: 'MOND-01', nation_name: 'Mondstadt', base_price: 12500, duration: '3 days / 2 nights', slots: 15, stops: 'Cider Lake, Windrise, Cathedral', image_path: 'images/mondstadt-hero.webp', link: 'mondstadt.php' },
    { nation: 'liyue', package_code: 'LIYUE-02', nation_name: 'Liyue', base_price: 15000, duration: '4 days / 3 nights', slots: 12, stops: 'Liyue Harbor, Mt. Aocang, Wangshu Inn', image_path: 'images/liyue-hero.jpg', link: 'liyue.php' },
    { nation: 'inazuma', package_code: 'INAZ-03', nation_name: 'Inazuma', base_price: 18000, duration: '4 days / 3 nights', slots: 10, stops: 'Nakurami Grand Shrine, Ritou Trading Port, Tenshukaku', image_path: 'images/hero-inazuma.webp', link: 'inazuma.php' },
    { nation: 'sumeru', package_code: 'SUME-04', nation_name: 'Sumeru', base_price: 14000, duration: '3 days / 3 nights', slots: 14, stops: 'Sumeru City Academy, Gandharva Village, Caravan Ribat', image_path: 'images/hero-sumeru.webp', link: 'sumeru.php' },
    { nation: 'fontaine', package_code: 'FONT-05', nation_name: 'Fontaine', base_price: 20000, duration: '5 days / 4 nights', slots: 8, stops: 'Court of Fontaine, Opera Epiclese, Lucine Fountain', image_path: 'images/hero-fontaine.webp', link: 'fontaine.php' },
    { nation: 'natlan', package_code: 'NATL-06', nation_name: 'Natlan', base_price: 16500, duration: '4 days / 3 nights', slots: 10, stops: 'Tepecac Stadium, Children of the Echoes Canyon, People of the Springs', image_path: 'images/hero-natlan.webp', link: 'natlan.php' },
    { nation: 'snezhnaya', package_code: 'SNEZ-07', nation_name: 'Snezhnaya', base_price: 22000, duration: '5 days / 4 nights', slots: 0, stops: 'Zapolyarny Palace Outskirts, Frost-bound Valleys, Glacial Outposts', image_path: 'images/hero-snezhnaya.png', link: 'snezhnaya.php' }
  ];

  const dbPackages = Array.isArray(window.TEYVAT_PACKAGES) ? window.TEYVAT_PACKAGES : [];
  const trips = defaultTrips.map(function mergeLiveDbData(item) {
    const match = dbPackages.find(function byCode(p) {
      return p.package_code === item.package_code;
    });
    return match ? Object.assign({}, item, match) : item;
  });

  let currentIndex = 0;

  const tripImg = document.getElementById('trip-img');
  const tripHeading = document.getElementById('trip-heading');
  const tripPrice = document.getElementById('trip-price');
  const tripDuration = document.getElementById('trip-duration');
  const tripStops = document.getElementById('trip-stops');
  const tripViewBtn = document.getElementById('trip-view-btn');
  const tripBookBtn = document.getElementById('trip-book-btn');
  const prevBtn = document.getElementById('prev-trip');
  const nextBtn = document.getElementById('next-trip');
  const dots = document.querySelectorAll('.trip-dot');
  const filterPills = document.querySelectorAll('.filter-pill');

  function renderTrip(index) {
    currentIndex = (index + trips.length) % trips.length;
    const trip = trips[currentIndex];
    const slots = Number(trip.slots ?? 0);

    tripImg.src = trip.image_path;
    tripImg.alt = `View of ${trip.nation_name}`;
    tripHeading.textContent = `${trip.nation_name} / ${trip.package_code}`;
    tripPrice.textContent = `${Number(trip.base_price).toLocaleString('en-PH')} PHP per person`;
    tripDuration.textContent = `${trip.duration} (${slots > 0 ? `${slots} slots left` : 'Sold Out'})`;
    tripStops.textContent = trip.stops;
    tripViewBtn.href = trip.link;

    if (slots > 0) {
      tripBookBtn.href = `book.php?package=${encodeURIComponent(trip.package_code)}`;
      tripBookBtn.textContent = 'Book Now';
      tripBookBtn.classList.remove('disabled');
      tripBookBtn.removeAttribute('aria-disabled');
    } else {
      tripBookBtn.removeAttribute('href');
      tripBookBtn.textContent = 'Sold Out (0 Slots)';
      tripBookBtn.classList.add('disabled');
      tripBookBtn.setAttribute('aria-disabled', 'true');
    }

    dots.forEach(function updateDotState(dot, i) {
      dot.classList.toggle('active', i === currentIndex);
    });
  }

  prevBtn.addEventListener('click', function () {
    renderTrip(currentIndex - 1);
  });

  nextBtn.addEventListener('click', function () {
    renderTrip(currentIndex + 1);
  });

  dots.forEach(function bindDotListener(dot) {
    dot.addEventListener('click', function (event) {
      renderTrip(Number(event.currentTarget.dataset.index));
    });
  });

  filterPills.forEach(function bindPillListener(pill) {
    pill.addEventListener('click', function (event) {
      const clickedPill = event.currentTarget;
      filterPills.forEach(function (btn) {
        btn.classList.remove('active');
      });
      clickedPill.classList.add('active');

      const nation = clickedPill.dataset.filter;
      if (nation === 'all') {
        renderTrip(0);
        return;
      }

      const matchedIndex = trips.findIndex(function (t) {
        return t.nation === nation;
      });
      if (matchedIndex !== -1) {
        renderTrip(matchedIndex);
      }
    });
  });

  renderTrip(0);
}

/* ===========================
   ABOUT US: POLAROID HOVER
   =========================== */

const journeyFrames = document.querySelectorAll('.journey-frame');

journeyFrames.forEach(function bindFrameHover(frame) {
  frame.addEventListener('mouseover', function (event) {
    const el = event.currentTarget;
    el.style.transform = 'rotate(0deg) scale(1.04)';
    el.style.zIndex = '10';
    el.style.transition = 'transform 0.25s ease';
  });

  frame.addEventListener('mouseout', function (event) {
    const el = event.currentTarget;
    el.style.transform = '';
    el.style.zIndex = '';
  });
});

/* ===========================
   POP-UP MODALS (INQUIRY & RESERVATION)
   =========================== */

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
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') dismissInquirySuccess();
  });
}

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
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') dismissReservationSuccess();
  });
}

/* ===========================
   ABOUT US: INQUIRY FORM
   =========================== */

const contactForm = document.querySelector('.contact-form');

if (contactForm) {
  const firstNameInput = document.getElementById('first-name');
  const lastNameInput = document.getElementById('last-name');
  const emailInput = document.getElementById('email');
  const subjectInput = document.getElementById('subject');
  const commentsInput = document.getElementById('comments');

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

  function validateInquiryForm() {
    let isFormValid = true;

    if (!isValidPersonName(firstNameInput.value)) {
      setFieldValidationState(firstNameInput, firstNameError, 'Enter a valid first name.');
      isFormValid = false;
    } else {
      setFieldValidationState(firstNameInput, firstNameError, '');
    }

    if (!isValidPersonName(lastNameInput.value)) {
      setFieldValidationState(lastNameInput, lastNameError, 'Enter a valid last name.');
      isFormValid = false;
    } else {
      setFieldValidationState(lastNameInput, lastNameError, '');
    }

    if (!isValidEmailFormat(emailInput.value)) {
      setFieldValidationState(emailInput, emailError, 'Please enter a valid email.');
      isFormValid = false;
    } else {
      setFieldValidationState(emailInput, emailError, '');
    }

    if (containsMarkupOrScript(subjectInput.value) || subjectInput.value.trim().length < 3) {
      setFieldValidationState(subjectInput, subjectError, 'Enter a valid subject.');
      isFormValid = false;
    } else {
      setFieldValidationState(subjectInput, subjectError, '');
    }

    if (containsMarkupOrScript(commentsInput.value) || commentsInput.value.trim().length < 10) {
      setFieldValidationState(commentsInput, commentsError, 'Enter at least 10 characters.');
      isFormValid = false;
    } else {
      setFieldValidationState(commentsInput, commentsError, '');
    }

    return isFormValid;
  }

  contactForm.addEventListener('submit', function (event) {
    if (!validateInquiryForm()) {
      event.preventDefault();
      formFeedback.textContent = 'Please fix the highlighted errors above before submitting.';
      formFeedback.style.color = '#ffd4d4';
    }
  });
}

/* ===========================
   BOOKING WIZARD: STEP 1 CALC
   =========================== */

const wizardStep1Form = document.getElementById('wizard-step1-form');

if (wizardStep1Form) {
  const basePrice = Number(document.getElementById('wizard-base-price').value) || 0;
  const maxSlots = Number(document.getElementById('wizard-max-slots').value) || 1;
  const countInput = document.getElementById('wizard-traveler-count');
  const decBtn = document.getElementById('btn-dec-travelers');
  const incBtn = document.getElementById('btn-inc-travelers');
  const addonBoxes = document.querySelectorAll('.wizard-addon-checkbox');
  const baseLineEl = document.getElementById('wizard-base-line');
  const addonLinesEl = document.getElementById('wizard-addon-lines');
  const totalEl = document.getElementById('wizard-estimated-total');

  function recalculateWizardTotal() {
    let count = parseInt(countInput.value, 10) || 1;
    if (count < 1) count = 1;
    if (count > maxSlots) count = maxSlots;
    countInput.value = count;

    const baseSub = basePrice * count;
    let addonsSub = 0;
    addonLinesEl.innerHTML = '';

    addonBoxes.forEach(function (box) {
      if (box.checked) {
        const unitPrice = Number(box.dataset.price) || 0;
        const lineTotal = unitPrice * count;
        addonsSub += lineTotal;

        const row = document.createElement('div');
        row.className = 'breakdown-row';
        row.innerHTML = `<span>${box.dataset.label}</span><span>&#8369;${lineTotal.toLocaleString('en-PH')}</span>`;
        addonLinesEl.appendChild(row);
      }
    });

    baseLineEl.textContent = `x ${count} = ${baseSub.toLocaleString('en-PH')}`;
    totalEl.textContent = `${(baseSub + addonsSub).toLocaleString('en-PH')} PHP`;
  }

  decBtn.addEventListener('click', function () {
    countInput.value = Math.max(1, (parseInt(countInput.value, 10) || 1) - 1);
    recalculateWizardTotal();
  });

  incBtn.addEventListener('click', function () {
    countInput.value = Math.min(maxSlots, (parseInt(countInput.value, 10) || 1) + 1);
    recalculateWizardTotal();
  });

  countInput.addEventListener('input', recalculateWizardTotal);
  addonBoxes.forEach(function (box) {
    box.addEventListener('change', recalculateWizardTotal);
  });

  recalculateWizardTotal();
}

/* ===========================
   MY BOOKINGS: FILTER TABS
   =========================== */

const bookingTabPills = document.querySelectorAll('.booking-tab-pill');

if (bookingTabPills.length > 0) {
  const reservationCards = document.querySelectorAll('.reservation-card');
  const emptyStateBox = document.getElementById('bookings-empty-state');
  const emptyStateText = document.getElementById('bookings-empty-text');

  const emptyMessages = {
    upcoming: 'No trips booked yet. Once you make a booking, your upcoming adventures will appear here.',
    past: 'No past trips yet. Once you complete a booking, your past adventures will appear here.',
    cancelled: 'No cancelled trips yet. If you cancel a booking, your cancelled adventures will appear here.'
  };

  function filterBookingsTab(selectedTab) {
    let visibleCount = 0;

    bookingTabPills.forEach(function (pill) {
      const isMatch = pill.dataset.tab === selectedTab;
      pill.classList.toggle('active', isMatch);
      pill.setAttribute('aria-selected', isMatch ? 'true' : 'false');
    });

    reservationCards.forEach(function (card) {
      const shouldShow = card.dataset.category === selectedTab;
      card.hidden = !shouldShow;
      if (shouldShow) visibleCount++;
    });

    if (emptyStateBox) {
      emptyStateBox.hidden = visibleCount > 0;
      if (emptyStateText && emptyMessages[selectedTab]) {
        emptyStateText.textContent = emptyMessages[selectedTab];
      }
    }
  }

  bookingTabPills.forEach(function (pill) {
    pill.addEventListener('click', function () {
      filterBookingsTab(pill.dataset.tab);
    });
  });

  filterBookingsTab('upcoming');
}

/* ===========================
   MY BOOKINGS: LIVE COUNTDOWN
   =========================== */

const countdownElements = document.querySelectorAll('.payment-countdown');

if (countdownElements.length > 0) {
  function updatePaymentCountdowns() {
    const now = Date.now();

    countdownElements.forEach(function (el) {
      const deadlineMs = Number(el.dataset.deadline) || 0;
      const diff = deadlineMs - now;

      if (diff <= 0) {
        el.textContent = 'EXPIRED';
        el.style.color = '#b42318';
        return;
      }

      const hours = Math.floor(diff / (1000 * 60 * 60));
      const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
      const seconds = Math.floor((diff % (1000 * 60)) / 1000);

      el.textContent =
        String(hours).padStart(2, '0') + 'h ' +
        String(minutes).padStart(2, '0') + 'm ' +
        String(seconds).padStart(2, '0') + 's';
    });
  }

  updatePaymentCountdowns();
  setInterval(updatePaymentCountdowns, 1000);
}