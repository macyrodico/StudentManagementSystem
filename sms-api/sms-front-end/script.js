
$(function () {
  const IDLE_MS = 30 * 60 * 1000;
  const SECRET_KEY = "BSIT31-OK";
  const UNIT_RATE = 450;
  const MISC_RATE = 1500;
  const UNIT_CAP = 24;
  const API_URL = "";
  let wrongTries = 0;

  const db = {
    user: null,
    unlocked: false,
    lastActive: Date.now(),

    classes: [
      { id: 1, code: "SIA101", name: "System Integration & Architecture", units: 3, sec: "BSIT 3-1", fac: "Prof. Santos", day: "Mon", time: "08:00-10:00", room: "Lab 1", slots: 15 },
      { id: 2, code: "NET102", name: "Computer Networks", units: 3, sec: "BSIT 3-1", fac: "Prof. Reyes", day: "Tue", time: "10:00-12:00", room: "Room 202", slots: 10 },
      { id: 3, code: "CAP101", name: "Capstone Project 1", units: 3, sec: "BSIT 3-1", fac: "Prof. Cruz", day: "Wed", time: "13:00-15:00", room: "Room 205", slots: 0 },
      { id: 4, code: "MATH12", name: "Discrete Math (Retake)", units: 3, sec: "IRR-1", fac: "Prof. Lim", day: "Thu", time: "08:00-10:00", room: "Room 104", slots: 6 }
    ],

    taggedIds: [1, 2],

    irregList: [
      {
        id: 1,
        standing: "Irregular",
        subj: "MATH12 - Discrete Math (Retake)",
        remark: "Grade 5.00 last sem",
        status: "Pending"
      }
    ],

    students: [
      { id: "2024-00101", name: "Student A", status: "Present" },
      { id: "2024-00102", name: "Student B", status: "Present" },
      { id: "2024-00103", name: "Student C", status: "Late" }
    ],

    attRecords: [
      { subj: "SIA101 - System Integration & Architecture", date: "2026-11-23", student: "Student A", status: "Present", abs: 0 },
      { subj: "NET102 - Computer Networks", date: "2026-11-24", student: "Student B", status: "Absent", abs: 1 }
    ],

    payment: {
      tag: "NONE",
      paid: false,
      orNum: null,
      orDate: null,
      orAmt: 0,
      totalPaid: 0
    },

    grades: [
      { code: "SIA101", name: "System Integration & Architecture", units: 3, mid: 1.25, fin: 1.25 },
      { code: "NET102", name: "Computer Networks", units: 3, mid: 1.50, fin: 1.50 }
    ],

    cleared: {
      fin: false,
      acad: true
    },

    docs: [
      {
        code: "DOC-2026-01",
        kind: "COR",
        qty: 1,
        purpose: "Enrollment copy",
        stage: "Processing"
      }
    ]
  };

  let pendingAction = null;

  function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, function (char) {
      return {
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;"
      }[char];
    });
  }

  function peso(amount) {
    return "₱" + Number(amount).toLocaleString("en-PH", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  function nameFromIdentifier(identifier) {
    const prefix = identifier.includes("@")
      ? identifier.split("@")[0]
      : identifier;

    return prefix
      .replace(/[._-]+/g, " ")
      .replace(/\b\w/g, char => char.toUpperCase())
      .trim() || "User";
  }

  function showTopAlert(type, message) {
    $("#topAlert")
      .removeClass("hidden msg-info msg-ok msg-warn msg-err")
      .addClass("msg-" + type)
      .text(message);
  }

  function clearErrors() {
    $(".err-text").text("");
  }

  function sendToServer(path, data, onSuccess, onFail) {
    if (API_URL === "") {
      onSuccess();
      return;
    }

    $.ajax({
      url: API_URL + path,
      method: "POST",
      contentType: "application/json",
      data: JSON.stringify(data)
    }).done(function () {
      onSuccess();
    }).fail(function () {
      showTopAlert("err", "Could not connect to the server. Please try again.");
      if (onFail) {
        onFail();
      }
    });
  }

  function loadFromServer() {
    if (API_URL === "") {
      return;
    }

    $.get(API_URL + "/billing", function (data) {
      db.payment.tag = data.tag;
      db.payment.totalPaid = data.totalPaid;
      renderBilling();
      renderDocs();
      renderStats();
    });

    $.get(API_URL + "/grades", function (data) {
      db.grades = data;
      renderGrades();
      renderClearance();
      renderDocs();
      renderStats();
    });

    $.get(API_URL + "/documents", function (data) {
      db.docs = data;
      renderDocs();
      renderStats();
    });
  }

  function saveActivity() {
    db.lastActive = Date.now();
    sessionStorage.setItem("sms_last", db.lastActive);
  }

  function isExpired(lastTime) {
    return Date.now() - lastTime >= IDLE_MS;
  }

  function checkSession() {
    if (db.user === null) {
      return false;
    }

    if (isExpired(db.lastActive)) {
      signOut("Your session expired due to inactivity. Please sign in again.");
      return false;
    }

    return true;
  }

  function showAllowedParts(role) {
    $("[data-roles]").each(function () {
      let allowedRoles = $(this).attr("data-roles").split(",");

      if (allowedRoles.indexOf(role) === -1) {
        $(this).addClass("hidden");
      } else {
        $(this).removeClass("hidden");
      }
    });
  }

  function signIn(user) {
    db.user = user;
    saveActivity();
    sessionStorage.setItem("sms_user", JSON.stringify(user));

    $("#authPage").addClass("hidden");
    $("#appShell").removeClass("hidden");

    $("#userLabel").text(user.name + " (" + user.email + ")");
    $("#roleLabel").text(user.role);
    $("#heroGreeting").text("Welcome back, " + user.name);
    $("#sessionTimer").text("Active session");

    showAllowedParts(user.role);
    refreshUI();
    goPage("dashboard");
    loadFromServer();
  }

  function signOut(message) {
    db.user = null;
    db.unlocked = false;
    pendingAction = null;

    sessionStorage.removeItem("sms_user");
    sessionStorage.removeItem("sms_last");

    $("#appShell").addClass("hidden");
    $("#codeModal").addClass("hidden");
    $("#orBox").addClass("hidden");
    $("#topAlert").addClass("hidden");
    $("#authPage").removeClass("hidden");

    $("#userLabel").text("");
    $("#roleLabel").text("");
    $("#loginForm")[0].reset();
    $("#signupForm")[0].reset();

    $('.tab-btn[data-tab="login"]').trigger("click");

    if (message) {
      $("#authMsg")
        .removeClass("hidden msg-ok msg-err")
        .addClass("msg-warn")
        .text(message);
    }
  }

  $("#logoutBtn").on("click", function () {
    signOut("You have successfully logged out.");
  });

  $(document).on("mousemove keydown click", function () {
    if (checkSession()) {
      saveActivity();
    }
  });

  setInterval(function () {
    if (checkSession()) {
      let timeLeft = IDLE_MS - (Date.now() - db.lastActive);
      let minutes = Math.ceil(timeLeft / 60000);
      $("#sessionTimer").text("Idle timeout: " + minutes + "m");
    }
  }, 5000);

  function runWithSecret(callback) {
    if (!checkSession()) {
      return;
    }

    if (db.unlocked) {
      callback();
      return;
    }

    pendingAction = callback;
    $("#codeInput").val("");

    if (!$("#confirmCodeBtn").prop("disabled")) {
      $("#errCode").text("");
    }

    $("#codeModal").removeClass("hidden");
  }

  $("#openCodeModal").on("click", function () {
    runWithSecret(function () {
      showTopAlert("ok", "Secret code verified.");
    });
  });

  $("#cancelCodeBtn").on("click", function () {
    pendingAction = null;
    $("#codeModal").addClass("hidden");
  });

  function lockCodeButton() {
    $("#confirmCodeBtn").prop("disabled", true);
    $("#errCode").text("Too many wrong tries. Please wait 30 seconds.");

    setTimeout(function () {
      wrongTries = 0;
      $("#confirmCodeBtn").prop("disabled", false);
      $("#errCode").text("");
    }, 30000);
  }

  $("#confirmCodeBtn").on("click", function () {
    if (!checkSession()) {
      return;
    }

    let enteredCode = $("#codeInput").val().trim();

    if (enteredCode !== SECRET_KEY) {
      wrongTries = wrongTries + 1;

      if (wrongTries >= 3) {
        lockCodeButton();
      } else {
        $("#errCode").text("Incorrect secret code. Tries left: " + (3 - wrongTries));
      }
      return;
    }

    wrongTries = 0;
    db.unlocked = true;
    $("#codeModal").addClass("hidden");

    if (pendingAction !== null) {
      pendingAction();
      pendingAction = null;
    }
  });

  $("#codeInput").on("keydown", function (event) {
    if (event.key === "Enter") {
      $("#confirmCodeBtn").trigger("click");
    }
  });

  $(".tab-btn, .forgot-link").on("click", function () {
    const tab = $(this).data("tab");

    $(".tab-btn").removeClass("active");

    if ($(this).hasClass("tab-btn")) {
      $(this).addClass("active");
    }

    $("#authMsg").addClass("hidden");
    $("#loginForm, #signupForm, #forgotBox").addClass("hidden");

    if (tab === "login") {
      $("#loginForm").removeClass("hidden");
    }

    if (tab === "signup") {
      $("#signupForm").removeClass("hidden");
    }

    if (tab === "forgot") {
      $("#forgotBox").removeClass("hidden");
      $("#forgotForm").removeClass("hidden")[0].reset();
      $("#forgotDone").addClass("hidden");
    }

    clearErrors();
  });

  $("#loginForm").on("submit", function (event) {
    event.preventDefault();
    clearErrors();

    const identifier = $("#loginId").val().trim();
    const password = $("#loginPw").val();

    let valid = true;

    if (!identifier) {
      $("#errLoginId").text("Email or ID is required.");
      valid = false;
    }

    if (!password || password.length < 6) {
      $("#errLoginPw").text("Password must contain at least 6 characters.");
      valid = false;
    }

    if (!valid) return;

    const lower = identifier.toLowerCase();
    let role = "Student";

    if (lower.includes("faculty")) role = "Faculty";
    else if (lower.includes("admin")) role = "Admin";
    else if (lower.includes("registrar")) role = "Registrar";
    else if (lower.includes("cashier")) role = "Cashier";

    signIn({
      name: nameFromIdentifier(identifier),
      email: identifier,
      role: role
    });
  });

  $("#signupForm").on("submit", function (event) {
    event.preventDefault();
    clearErrors();

    const name = $("#regName").val().trim();
    const code = $("#regCode").val().trim();
    const email = $("#regEmail").val().trim();
    const role = $("#regRole").val();
    const password = $("#regPw").val();

    let valid = true;

    if (!name) {
      $("#errRegName").text("Full name is required.");
      valid = false;
    }

    if (!code) {
      $("#errRegCode").text("Student or Employee ID is required.");
      valid = false;
    }

    if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      $("#errRegEmail").text("Enter a valid email address.");
      valid = false;
    }

    if (!password || password.length < 6) {
      $("#errRegPw").text("Password must contain at least 6 characters.");
      valid = false;
    }

    if (!valid) return;

    signIn({
      name: name,
      email: email,
      role: role
    });

    showTopAlert("ok", "Account successfully created.");
  });

  $("#forgotForm").on("submit", function (event) {
    event.preventDefault();
    $("#errForgotEmail").text("");

    let email = $("#forgotEmail").val().trim();
    let emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    if (!emailPattern.test(email)) {
      $("#errForgotEmail").text("Enter a valid email address.");
      return;
    }

    let button = $("#forgotForm button");
    button.prop("disabled", true).text("Sending...");

    sendToServer("/forgot-password", { email: email }, function () {
      button.prop("disabled", false).text("Send Reset Link");
      $("#forgotForm").addClass("hidden");
      $("#forgotTarget").text(email);
      $("#forgotDone").removeClass("hidden");
    }, function () {
      button.prop("disabled", false).text("Send Reset Link");
      $("#errForgotEmail").text("Could not send the reset link. Please try again.");
    });
  });

  $("#goLoginBtn").on("click", function () {
    $('.tab-btn[data-tab="login"]').trigger("click");
  });

  function goPage(page) {
    $(".dash-nav-btn, .side-btn").removeClass("active");

    $('[data-page="' + page + '"]').addClass("active");

    $(".page-view").removeClass("active");
    $("#page-" + page).addClass("active");
  }

  $(".dash-nav-btn, .side-btn, .jump-btn").on("click", function () {
    const page = $(this).data("page") || $(this).data("go");

    if (page) goPage(page);
  });

  function renderClasses() {
    const $rows = $("#schedRows").empty();
    const $subjectSelects = $("#sSubj, #irregSubj").empty();
    const $attendanceSelect = $("#attClassSel").empty();

    db.classes.forEach(function (item) {
      $rows.append(`
        <tr>
          <td><strong>${escapeHTML(item.code)}</strong></td>
          <td>${escapeHTML(item.name)}</td>
          <td>${escapeHTML(item.sec)}</td>
          <td>${escapeHTML(item.fac)}</td>
          <td>${escapeHTML(item.day)} ${escapeHTML(item.time)}</td>
          <td>${escapeHTML(item.room)}</td>
        </tr>
      `);

      $subjectSelects.append(
        $("<option>", {
          value: item.id,
          text: item.code + " - " + item.name
        })
      );

      $attendanceSelect.append(
        $("<option>", {
          value: item.code + " - " + item.name,
          text: item.code + " (" + item.sec + ")"
        })
      );
    });
  }

  $("#schedForm").on("submit", function (event) {
    event.preventDefault();
    $("#errSched").text("");

    const selected = Number($("#sSubj").val());
    const subject = db.classes.find(item => item.id === selected);

    const section = $("#sSec").val().trim();
    const faculty = $("#sFac").val().trim();
    const day = $("#sDay").val();
    const time = $("#sTime").val();
    const room = $("#sRoom").val().trim();

    if (!subject || !section || !faculty || !room) {
      $("#errSched").text("Please complete all schedule fields.");
      return;
    }

    const conflict = db.classes.find(item =>
      item.day === day &&
      item.time === time &&
      (
        item.room.toLowerCase() === room.toLowerCase() ||
        item.fac.toLowerCase() === faculty.toLowerCase()
      )
    );

    if (conflict) {
      $("#errSched").text("Schedule conflict detected. Check the room or faculty availability.");
      return;
    }

    db.classes.push({
      id: Date.now(),
      code: subject.code,
      name: subject.name,
      units: subject.units,
      sec: section,
      fac: faculty,
      day: day,
      time: time,
      room: room,
      slots: 25
    });

    $("#sSec, #sRoom").val("");

    refreshUI();
    showTopAlert("ok", "Class schedule successfully added.");
  });

  function renderAttendance() {
    const $roster = $("#rosterRows").empty();
    const $logs = $("#attLogRows").empty();

    db.students.forEach(function (student, index) {
      $roster.append(`
        <tr>
          <td>${escapeHTML(student.id)}</td>
          <td>${escapeHTML(student.name)}</td>
          <td>
            <select class="r-status" data-index="${index}">
              <option value="Present" ${student.status === "Present" ? "selected" : ""}>Present</option>
              <option value="Absent" ${student.status === "Absent" ? "selected" : ""}>Absent</option>
              <option value="Late" ${student.status === "Late" ? "selected" : ""}>Late</option>
              <option value="Excused" ${student.status === "Excused" ? "selected" : ""}>Excused</option>
            </select>
          </td>
        </tr>
      `);
    });

    db.attRecords.forEach(function (record) {
      const badge = record.status === "Absent"
        ? "b-err"
        : record.status === "Late"
          ? "b-warn"
          : "b-ok";

      $logs.append(`
        <tr>
          <td>${escapeHTML(record.subj)}<br>${escapeHTML(record.student || "")}</td>
          <td>${escapeHTML(record.date)}</td>
          <td><span class="badge ${badge}">${escapeHTML(record.status)}</span></td>
          <td>${record.abs}</td>
        </tr>
      `);
    });
  }

  $("#submitAttBtn").on("click", function () {
    const subject = $("#attClassSel").val();
    const date = $("#attDateInput").val();

    if (!subject || !date) {
      showTopAlert("warn", "Select a class and attendance date first.");
      return;
    }

    $("#rosterRows .r-status").each(function () {
      const index = Number($(this).data("index"));
      const status = $(this).val();
      const student = db.students[index];

      if (!student) return;

      student.status = status;

      const previousAbsences = db.attRecords.filter(record =>
        record.student === student.name &&
        record.subj === subject &&
        record.status === "Absent"
      ).length;

      const exists = db.attRecords.some(record =>
        record.student === student.name &&
        record.subj === subject &&
        record.date === date
      );

      if (exists) {
        const record = db.attRecords.find(record =>
          record.student === student.name &&
          record.subj === subject &&
          record.date === date
        );

        record.status = status;
        record.abs = previousAbsences + (status === "Absent" ? 1 : 0);
      } else {
        db.attRecords.unshift({
          subj: subject,
          date: date,
          student: student.name,
          status: status,
          abs: previousAbsences + (status === "Absent" ? 1 : 0)
        });
      }
    });

    renderAttendance();
    renderStats();

    showTopAlert("ok", "Attendance successfully saved.");
  });

  function getUnits() {
    return db.classes
      .filter(item => db.taggedIds.includes(item.id))
      .reduce((total, item) => total + item.units, 0);
  }

  function renderEnrollment() {
    const usedUnits = getUnits();

    $("#unitTotal").text(usedUnits);

    const $available = $("#availRows").empty();

    db.classes.forEach(function (item) {
      const tagged = db.taggedIds.includes(item.id);

      const conflict = !tagged && db.classes.some(other =>
        db.taggedIds.includes(other.id) &&
        other.day === item.day &&
        other.time === item.time
      );

      const exceedsLimit = usedUnits + item.units > UNIT_CAP;

      let action = '<span class="badge b-ok">Tagged</span>';

      if (!tagged) {
        if (item.slots <= 0) {
          action = '<button class="btn btn-light btn-sm" disabled>No Slots</button>';
        } else if (conflict) {
          action = '<button class="btn btn-light btn-sm" disabled>Conflict</button>';
        } else if (exceedsLimit) {
          action = '<button class="btn btn-light btn-sm" disabled>Unit Cap</button>';
        } else {
          action = `<button class="btn btn-maroon btn-sm do-tag" data-id="${item.id}">Tag</button>`;
        }
      }

      $available.append(`
        <tr>
          <td><strong>${escapeHTML(item.code)}</strong></td>
          <td>${escapeHTML(item.name)}</td>
          <td>${item.units}</td>
          <td>${escapeHTML(item.day)} ${escapeHTML(item.time)} (${escapeHTML(item.room)})</td>
          <td>${item.slots}</td>
          <td>${action}</td>
        </tr>
      `);
    });

    const $tagged = $("#taggedRows").empty();

    db.classes
      .filter(item => db.taggedIds.includes(item.id))
      .forEach(function (item) {
        $tagged.append(`
          <tr>
            <td><strong>${escapeHTML(item.code)}</strong></td>
            <td>${escapeHTML(item.name)}</td>
            <td>${item.units}</td>
            <td>
              <button class="btn btn-light btn-sm do-drop" data-id="${item.id}">Drop</button>
            </td>
          </tr>
        `);
      });

    const $requests = $("#irregRows").empty();
    const canApprove = db.user &&
      ["Registrar", "Admin"].includes(db.user.role);

    db.irregList.forEach(function (item) {
      const badge = item.status === "Approved" ? "b-ok" : "b-warn";

      const action = canApprove && item.status === "Pending"
        ? `<button class="btn btn-maroon btn-sm do-approve" data-id="${item.id}">Approve</button>`
        : "—";

      $requests.append(`
        <tr>
          <td>${escapeHTML(item.standing)}</td>
          <td>${escapeHTML(item.subj)}</td>
          <td>${escapeHTML(item.remark)}</td>
          <td><span class="badge ${badge}">${escapeHTML(item.status)}</span></td>
          <td>${action}</td>
        </tr>
      `);
    });

    renderBilling();
    renderStats();
  }

  $(document).on("click", ".do-tag", function () {
    const id = Number($(this).data("id"));
    const item = db.classes.find(record => record.id === id);

    if (!item || item.slots <= 0) return;

    if (db.taggedIds.includes(id)) return;

    if (getUnits() + item.units > UNIT_CAP) {
      showTopAlert("warn", "You have exceeded the 24-unit limit.");
      return;
    }

    const conflict = db.classes.some(other =>
      db.taggedIds.includes(other.id) &&
      other.day === item.day &&
      other.time === item.time
    );

    if (conflict) {
      showTopAlert("warn", "This subject conflicts with another tagged class.");
      return;
    }

    db.taggedIds.push(id);
    item.slots--;

    db.payment.paid = false;

    renderEnrollment();
    showTopAlert("ok", item.code + " successfully tagged.");
  });

  $(document).on("click", ".do-drop", function () {
    const id = Number($(this).data("id"));
    const item = db.classes.find(record => record.id === id);

    db.taggedIds = db.taggedIds.filter(taggedId => taggedId !== id);

    if (item) item.slots++;

    db.payment.paid = false;
    db.payment.orNum = null;

    renderEnrollment();
    $("#orBox").addClass("hidden");

    showTopAlert("ok", "Subject successfully dropped.");
  });

  $("#irregForm").on("submit", function (event) {
    event.preventDefault();
    $("#errIrreg").text("");

    const standing = $("#irregType").val();
    const subjectId = Number($("#irregSubj").val());
    const subject = db.classes.find(item => item.id === subjectId);
    const remark = $("#irregNote").val().trim();

    if (!subject || !remark) {
      $("#errIrreg").text("Please select a subject and enter a remark.");
      return;
    }

    db.irregList.push({
      id: Date.now(),
      standing: standing,
      subj: subject.code + " - " + subject.name,
      remark: remark,
      status: "Pending"
    });

    $("#irregNote").val("");

    renderEnrollment();
    showTopAlert("ok", "Tagging request successfully submitted.");
  });

  $(document).on("click", ".do-approve", function () {
    const id = Number($(this).data("id"));

    runWithSecret(function () {
      const request = db.irregList.find(item => item.id === id);

      if (!request) return;

      request.status = "Approved";

      renderEnrollment();
      showTopAlert("ok", "Tagging request approved.");
    });
  });

  function calculateBill() {
    let units = getUnits();
    let tuition = units * UNIT_RATE;
    let misc = 0;
    let discount = 0;

    if (units > 0) {
      misc = MISC_RATE;
    }

    if (db.payment.tag === "FHE_RA10931") {
      discount = tuition;
    } else if (db.payment.tag === "SCHOLAR_50") {
      discount = tuition * 0.5;
    }

    let net = tuition + misc - discount - db.payment.totalPaid;

    if (net < 0) {
      net = 0;
    }

    return {
      units: units,
      tuition: tuition,
      misc: misc,
      discount: discount,
      net: net
    };
  }

  function renderBilling() {
    let bill = calculateBill();

    $("#fUnits").text(bill.units);
    $("#fTuition").text(peso(bill.tuition));
    $("#fMisc").text(peso(bill.misc));
    $("#fDisc").text("-" + peso(bill.discount));
    $("#fPaid").text("-" + peso(db.payment.totalPaid));
    $("#fNet").text(peso(bill.net));
    $("#fheSelect").val(db.payment.tag);

    db.payment.paid = bill.net === 0 && db.payment.totalPaid > 0;
    db.cleared.fin = bill.net === 0;

    $("#payTestBtn").prop("disabled", bill.net === 0);
    $("#showOrBtn").prop("disabled", db.payment.orDate === null);
    $("#saveTagBtn").prop("disabled", true);
    $("#errPay").text("");

    renderClearance();
  }

  $("#fheSelect").on("change", function () {
    let sameTag = $(this).val() === db.payment.tag;
    $("#saveTagBtn").prop("disabled", sameTag);
  });

  $("#saveTagBtn").on("click", function () {
    let selectedTag = $("#fheSelect").val();

    runWithSecret(function () {
      sendToServer("/billing/tag", { tag: selectedTag }, function () {
        db.payment.tag = selectedTag;
        renderBilling();
        renderDocs();
        renderStats();
        showTopAlert("ok", "Scholarship or FHE tag updated.");
      });
    });
  });

  $("#payTestBtn").on("click", function () {
    if (!checkSession()) {
      return;
    }

    let bill = calculateBill();

    if (bill.net <= 0) {
      $("#errPay").text("There is no outstanding balance.");
      return;
    }

    $("#payTestBtn").prop("disabled", true);

    sendToServer("/payments", { amount: bill.net }, function () {
      let receiptNumber = "OR-" + Math.floor(100000 + Math.random() * 900000);

      db.payment.totalPaid = db.payment.totalPaid + bill.net;
      db.payment.orNum = receiptNumber;
      db.receiptNumber = receiptNumber;
      db.payment.orDate = new Date().toLocaleString();
      db.payment.orAmt = bill.net;
      
      renderBilling();
      renderDocs();
      renderStats();
      openOfficialReceipt();
      showTopAlert("ok", "Test payment successful. Official receipt generated.");
    }, function () {
      $("#payTestBtn").prop("disabled", false);
    });
  });

  function openOfficialReceipt() {
    if (!checkSession() || db.payment.orDate === null) {
      return;
    }

    $("#orNo").text(db.receiptNumber);
    $("#orTime").text(db.payment.orDate);
    $("#orAmt").text(peso(db.payment.orAmt));
    $("#orBox").removeClass("hidden");
  }

  $("#showOrBtn").on("click", openOfficialReceipt);

  function validGrade(value) {
    if (value === "") {
      return false;
    }

    let grade = Number(value);
    return grade >= 1 && grade <= 5;
  }

  function calculateSubjectGrade(midterm, finalGrade) {
    let average = (Number(midterm) + Number(finalGrade)) / 2;
    return Math.round(average * 4) / 4;
  }

  function calculateGWA() {
    let weightedTotal = 0;
    let totalUnits = 0;
    let hasFailed = false;

    for (let i = 0; i < db.grades.length; i++) {
      let item = db.grades[i];
      let grade = calculateSubjectGrade(item.mid, item.fin);

      if (grade > 3) {
        hasFailed = true;
      }

      weightedTotal = weightedTotal + grade * item.units;
      totalUnits = totalUnits + item.units;
    }

    let gwa = null;
    let standing = "Regular";

    if (totalUnits > 0) {
      gwa = weightedTotal / totalUnits;

      if (hasFailed) {
        standing = "For Review / Failed";
      } else if (gwa <= 1.50) {
        standing = "President's Lister";
      } else if (gwa <= 1.75) {
        standing = "Dean's Lister";
      }
    }

    return {
      gwa: gwa,
      standing: standing,
      units: totalUnits,
      hasFailed: hasFailed
    };
  }

  function renderGrades() {
    $("#gradeInputRows").empty();
    $("#gradeReportRows").empty();

    for (let i = 0; i < db.grades.length; i++) {
      let item = db.grades[i];
      let grade = calculateSubjectGrade(item.mid, item.fin);
      let status = "Passed";
      let badge = "b-ok";

      if (grade >= 5) {
        status = "Failed";
        badge = "b-err";
      } else if (grade > 3) {
        status = "Conditional";
        badge = "b-warn";
      }

      let inputRow = '<tr data-index="' + i + '">';
      inputRow += "<td>Student Roster</td>";
      inputRow += "<td>" + escapeHTML(item.code) + " - " + escapeHTML(item.name) + " (" + item.units + "u)</td>";
      inputRow += '<td><input type="number" step="0.25" min="1" max="5" class="g-mid" value="' + item.mid.toFixed(2) + '"></td>';
      inputRow += '<td><input type="number" step="0.25" min="1" max="5" class="g-fin" value="' + item.fin.toFixed(2) + '"></td>';
      inputRow += '<td class="g-chk"></td>';
      inputRow += "</tr>";
      $("#gradeInputRows").append(inputRow);

      let reportRow = "<tr>";
      reportRow += "<td><strong>" + escapeHTML(item.code) + "</strong></td>";
      reportRow += "<td>" + escapeHTML(item.name) + "</td>";
      reportRow += "<td>" + item.units + "</td>";
      reportRow += "<td>" + item.mid.toFixed(2) + "</td>";
      reportRow += "<td>" + item.fin.toFixed(2) + "</td>";
      reportRow += "<td><strong>" + grade.toFixed(2) + "</strong></td>";
      reportRow += '<td><span class="badge ' + badge + '">' + status + "</span></td>";
      reportRow += "</tr>";
      $("#gradeReportRows").append(reportRow);
    }

    let result = calculateGWA();

    if (result.gwa === null) {
      $("#gwaVal").text("—");
    } else {
      $("#gwaVal").text(result.gwa.toFixed(2));
    }

    $("#standingVal").text(result.standing);
    $("#gradeUnitsVal").text(result.units);

    validateGradeInputs();
  }

  function validateGradeInputs() {
    let allValid = true;

    $("#gradeInputRows tr").each(function () {
      let midterm = $(this).find(".g-mid").val();
      let finalGrade = $(this).find(".g-fin").val();

      if (validGrade(midterm) && validGrade(finalGrade)) {
        $(this).find(".g-chk").html('<span class="badge b-ok">OK</span>');
      } else {
        $(this).find(".g-chk").html('<span class="badge b-err">Invalid</span>');
        allValid = false;
      }
    });

    $("#saveGradesBtn").prop("disabled", !allValid);
    return allValid;
  }

  $(document).on("input", ".g-mid, .g-fin", validateGradeInputs);

  $("#saveGradesBtn").on("click", function () {
    if (!checkSession()) {
      return;
    }

    if (!validateGradeInputs()) {
      showTopAlert("warn", "Please enter valid grades from 1.00 to 5.00.");
      return;
    }

    let newGrades = [];

    $("#gradeInputRows tr").each(function () {
      let index = Number($(this).data("index"));
      let oldGrade = db.grades[index];

      newGrades.push({
        code: oldGrade.code,
        name: oldGrade.name,
        units: oldGrade.units,
        mid: Number($(this).find(".g-mid").val()),
        fin: Number($(this).find(".g-fin").val())
      });
    });

    sendToServer("/grades", newGrades, function () {
      db.grades = newGrades;
      renderGrades();
      renderClearance();
      renderDocs();
      renderStats();
      showTopAlert("ok", "Grades saved and GWA computed.");
    });
  });

  const DOC_STEPS = [
    "Pending Clearance",
    "Processing",
    "Ready for Pick-up",
    "Released"
  ];

  function setBadge(selector, isCleared, pendingText, pendingClass) {
    if (isCleared) {
      $(selector).text("Cleared").attr("class", "badge b-ok");
    } else {
      $(selector).text(pendingText).attr("class", "badge " + pendingClass);
    }
  }

  function isStudentCleared() {
    return db.cleared.fin && db.cleared.acad;
  }

  function renderClearance() {
    db.cleared.acad = !calculateGWA().hasFailed;

    setBadge("#cFin", db.cleared.fin, "Pending", "b-warn");
    setBadge("#cAcad", db.cleared.acad, "Pending", "b-warn");
    setBadge("#cAll", isStudentCleared(), "Hold", "b-err");

    $("#clearBtn").prop("disabled", !isStudentCleared());
  }

  $("#clearBtn").on("click", function () {
    runWithSecret(function () {
      if (!isStudentCleared()) {
        showTopAlert("warn", "The student still has a pending clearance.");
        return;
      }

      sendToServer("/clearance/verify", {}, function () {
        showTopAlert("ok", "Student clearance verified.");
      });
    });
  });

  function checkCopies() {
    let quantity = Number($("#docQty").val());
    let valid = Number.isInteger(quantity) && quantity >= 1 && quantity <= 5;

    if (valid) {
      $("#errDocQty").text("");
    } else {
      $("#errDocQty").text("Enter a quantity from 1 to 5.");
    }

    $("#docForm button").prop("disabled", !valid);
    return valid;
  }

  $("#docQty").on("input", checkCopies);

  $("#docForm").on("submit", function (event) {
    event.preventDefault();

    if (!checkSession()) {
      return;
    }

    $("#errDocPurpose").text("");

    let purpose = $("#docPurpose").val().trim();

    if (!checkCopies()) {
      return;
    }

    if (purpose === "") {
      $("#errDocPurpose").text("Purpose is required.");
      return;
    }

    let request = {
      code: "DOC-2026-" + Math.floor(100 + Math.random() * 899),
      kind: $("#docKind").val(),
      qty: Number($("#docQty").val()),
      purpose: purpose,
      stage: "Pending Clearance"
    };

    $("#docForm button").prop("disabled", true);

    sendToServer("/documents", request, function () {
      db.docs.unshift(request);
      $("#docPurpose").val("");
      $("#docQty").val(1);
      $("#docForm button").prop("disabled", false);

      renderDocs();
      renderStats();
      showTopAlert("ok", "Document request successfully submitted.");
    }, function () {
      $("#docForm button").prop("disabled", false);
    });
  });

  function renderDocs() {
    $("#docList").empty();

    let isStaff = false;

    if (db.user !== null) {
      isStaff = db.user.role === "Registrar" || db.user.role === "Admin";
    }

    for (let i = 0; i < db.docs.length; i++) {
      let request = db.docs[i];
      let currentStep = DOC_STEPS.indexOf(request.stage);

      let html = "<div style=\"border:1px solid var(--line);\">";
      html += "<strong>" + escapeHTML(request.code) + "</strong> — " + escapeHTML(request.kind);
      html += " (" + request.qty + " copy/copies)";
      html += '<p style="margin:5px 0;">Purpose: ' + escapeHTML(request.purpose) + "</p>";
      html += '<div class="step-bar">';

      for (let j = 0; j < DOC_STEPS.length; j++) {
        let className = "step-item";

        if (j < currentStep) {
          className = "step-item done";
        } else if (j === currentStep) {
          className = "step-item now";
        }

        html += '<span class="' + className + '">' + DOC_STEPS[j] + "</span>";
      }

      html += "</div>";

      if (isStaff && currentStep < DOC_STEPS.length - 1) {
        let locked = "";

        if (currentStep === 0 && !isStudentCleared()) {
          locked = "disabled";
        }

        html += '<button class="btn btn-maroon btn-sm next-stage" data-code="' + escapeHTML(request.code) + '" ' + locked + ">";
        html += "Next: " + DOC_STEPS[currentStep + 1] + "</button>";

        if (locked !== "") {
          html += '<div class="err-text">Clearance is required before processing.</div>';
        }
      }

      html += "</div>";
      $("#docList").append(html);
    }
  }

  $(document).on("click", ".next-stage", function () {
    let code = $(this).data("code");

    runWithSecret(function () {
      for (let i = 0; i < db.docs.length; i++) {
        let request = db.docs[i];
        let step = DOC_STEPS.indexOf(request.stage);

        if (request.code === code && step < DOC_STEPS.length - 1) {
          if (step === 0 && !isStudentCleared()) {
            showTopAlert("warn", "Clearance is required before processing.");
            return;
          }

          let nextStage = DOC_STEPS[step + 1];

          sendToServer("/documents/status", { code: code, stage: nextStage }, function () {
            request.stage = nextStage;
            renderDocs();
            renderStats();
            showTopAlert("ok", "Document request status updated.");
          });
        }
      }
    });
  });

  function renderStats() {
    if (!db.user) return;

    const role = db.user.role;
    const units = getUnits();
    const percentage = Math.min(100, Math.round((units / UNIT_CAP) * 100));
    const bill = calculateBill();
    const openRequests = db.docs.filter(item => item.stage !== "Released").length;
    const gwa = calculateGWA();

    const $cards = $("#statCards").empty();

    if (role === "Faculty") {
      $("#heroSubtext").text(
        "A.Y. 2026–2027 · 1st Semester · Faculty teaching, attendance, and grade encoding hub"
      );

      $("#heroStandingChip").text("Faculty POV · Teaching");

      $cards.append(`
        <div class="stat-box">
          <div class="stat-title">Scheduled Classes</div>
          <div class="stat-num">${db.classes.length}</div>
          <div class="stat-sub">Active sections</div>
        </div>
        <div class="stat-box">
          <div class="stat-title">Roster Students</div>
          <div class="stat-num">${db.students.length}</div>
          <div class="stat-sub">Attendance roster</div>
        </div>
        <div class="stat-box">
          <div class="stat-title">Encoded Subjects</div>
          <div class="stat-num">${db.grades.length}</div>
          <div class="stat-sub">Grade records</div>
        </div>
        <div class="stat-box">
          <div class="stat-title">Attendance Logs</div>
          <div class="stat-num">${db.attRecords.length}</div>
          <div class="stat-sub">Recorded entries</div>
        </div>
      `);

      return;
    }

    if (["Admin", "Registrar", "Cashier"].includes(role)) {
      $("#heroSubtext").text(
        "A.Y. 2026–2027 · 1st Semester · " + role + " operations and records hub"
      );

      $("#heroStandingChip").text(role + " POV · Operations");

      $cards.append(`
        <div class="stat-box">
          <div class="stat-title">Open Document Requests</div>
          <div class="stat-num">${openRequests}</div>
          <div class="stat-sub">Registrar queue</div>
        </div>
        <div class="stat-box">
          <div class="stat-title">Tagging Requests</div>
          <div class="stat-num">${db.irregList.length}</div>
          <div class="stat-sub">Irregular / retake</div>
        </div>
        <div class="stat-box">
          <div class="stat-title">Assessed Balance</div>
          <div class="stat-num">${peso(bill.net)}</div>
          <div class="stat-sub">Current assessment</div>
        </div>
        <div class="stat-box">
          <div class="stat-title">Clearance Status</div>
          <div class="stat-num">${db.cleared.fin && db.cleared.acad ? "Cleared" : "Hold"}</div>
          <div class="stat-sub">Finance and academic</div>
        </div>
      `);

      return;
    }

    $("#heroSubtext").text(
      "A.Y. 2026–2027 · 1st Semester · Student academic, fee, and registrar hub"
    );

    $("#heroStandingChip").text("Standing: " + gwa.standing);

    $cards.append(`
      <div class="stat-box">
        <div class="stat-title">Tagged Units</div>
        <div class="stat-num">${units} / ${UNIT_CAP}</div>
        <div class="mini-progress">
          <span style="width:${percentage}%"></span>
        </div>
        <div class="stat-sub">${percentage}% of maximum load</div>
      </div>
      <div class="stat-box">
        <div class="stat-title">Current GWA</div>
        <div class="stat-num">${gwa.gwa !== null ? gwa.gwa.toFixed(2) : "—"}</div>
        <div class="stat-sub">1.00–5.00 grading scale</div>
      </div>
      <div class="stat-box">
        <div class="stat-title">Net Balance</div>
        <div class="stat-num">${peso(bill.net)}</div>
        <div class="stat-sub">${db.payment.paid ? "Settled" : "Tuition and fees"}</div>
      </div>
      <div class="stat-box">
        <div class="stat-title">Document Requests</div>
        <div class="stat-num">${openRequests}</div>
        <div class="stat-sub">Active / in progress</div>
      </div>
    `);
  }

  function refreshUI() {
    renderClasses();
    renderAttendance();
    renderEnrollment();
    renderGrades();
    renderDocs();
    renderBilling();
    renderClearance();
    renderStats();
  }

  $("#attDateInput").val(new Date().toISOString().slice(0, 10));

  let savedUser = sessionStorage.getItem("sms_user");
  let savedTime = Number(sessionStorage.getItem("sms_last"));

  if (savedUser !== null) {
    if (isExpired(savedTime)) {
      signOut("Your session expired due to inactivity. Please sign in again.");
    } else {
      signIn(JSON.parse(savedUser));
    }
  }
});
