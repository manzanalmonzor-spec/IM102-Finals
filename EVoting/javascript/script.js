document.addEventListener("DOMContentLoaded", function () {
  const studentTab = document.getElementById("studentTab");
  const adminTab = document.getElementById("adminTab");

  const studentForm = document.getElementById("studentForm");
  const adminForm = document.getElementById("adminForm");

  const studentIdInput = document.getElementById("student_id");
  const studentPasswordInput = document.getElementById("student_password");
  const idCount = document.getElementById("idCount");
  const studentPreview = document.getElementById("studentPreview");
  const previewAvatar = document.getElementById("previewAvatar");
  const previewName = document.getElementById("previewName");
  const previewCourse = document.getElementById("previewCourse");
  const previewYear = document.getElementById("previewYear");
  const studentError = document.getElementById("studentError");
  const adminError = document.getElementById("adminError");
  const studentLoginBtn = document.getElementById("studentLoginBtn");

  const togglePassword = document.getElementById("togglePassword");
  const adminPassword = document.getElementById("admin_password");

  let studentIsValid = false;
  let typingTimer = null;
  let passwordTimer = null;
  let passwordIsValid = false;
  let isSubmitting = false;

  function switchTab(tab) {
    if (tab === "student") {
      studentTab.classList.add("active");
      adminTab.classList.remove("active");
      studentForm.classList.add("active");
      adminForm.classList.remove("active");
      hideError(adminError);
    } else {
      adminTab.classList.add("active");
      studentTab.classList.remove("active");
      adminForm.classList.add("active");
      studentForm.classList.remove("active");
      hideError(studentError);
    }
  }

  function showError(element, message) {
    element.textContent = message;
    element.classList.add("show");
  }

  function hideError(element) {
    element.textContent = "";
    element.classList.remove("show");
  }

  function showPreview(data) {
    previewAvatar.textContent = getInitials(data.name);
    previewName.textContent = data.name;
    previewCourse.textContent = data.course;
    previewYear.textContent = data.year_label + " Level";
    studentPreview.classList.add("show");
  }

  function hidePreview() {
    studentPreview.classList.remove("show");
    previewAvatar.textContent = "SA";
    previewName.textContent = "Student Name";
    previewCourse.textContent = "Course";
    previewYear.textContent = "Year Level";
  }

  function getInitials(name) {
    if (!name) return "SA";
    return name
      .trim()
      .split(/\s+/)
      .map(word => word.charAt(0))
      .join("")
      .toUpperCase()
      .slice(0, 2);
  }

  function setStudentButtonState() {
    studentLoginBtn.disabled = !studentIsValid;
  }

  async function validateStudentId(studentId) {
    try {
      const response = await fetch(`php/check_student.php?student_id=${encodeURIComponent(studentId)}&_=${Date.now()}`);
      const data = await response.json();

      if (data.valid) {
        studentIsValid = true;
        hideError(studentError);
      } else {
        studentIsValid = false;
        showError(studentError, data.message || "Invalid student ID.");
      }
    } catch (error) {
      studentIsValid = false;
      showError(studentError, "Unable to verify student ID right now.");
    }

    setStudentButtonState();
  }

  async function validatePassword(studentId, password) {
    try {
      const formData = new FormData();
      formData.append("student_id", studentId);
      formData.append("password", password);

      const response = await fetch("php/check_password.php", {
        method: "POST",
        body: formData
      });
      const data = await response.json();

      if (data.valid) {
        passwordIsValid = true;
        showPreview(data);
      } else {
        passwordIsValid = false;
        hidePreview();
      }
    } catch (error) {
      passwordIsValid = false;
      hidePreview();
    }
  }

  if (studentTab && adminTab) {
    studentTab.addEventListener("click", function () {
      switchTab("student");
    });

    adminTab.addEventListener("click", function () {
      switchTab("admin");
    });
  }

  if (togglePassword && adminPassword) {
    togglePassword.addEventListener("click", function () {
      if (adminPassword.type === "password") {
        adminPassword.type = "text";
        togglePassword.textContent = "Hide";
      } else {
        adminPassword.type = "password";
        togglePassword.textContent = "Show";
      }
    });
  }

  if (studentIdInput) {
    studentIdInput.addEventListener("input", function () {
      let cleanValue = this.value.replace(/\D/g, "").slice(0, 12);
      this.value = cleanValue;
      idCount.textContent = `${cleanValue.length}/12`;

      studentIsValid = false;
      passwordIsValid = false;
      setStudentButtonState();
      hideError(studentError);
      hidePreview();

      if (typingTimer) {
        clearTimeout(typingTimer);
      }
      if (passwordTimer) {
        clearTimeout(passwordTimer);
      }

      if (cleanValue.length < 12) {
        return;
      }

      typingTimer = setTimeout(function () {
        validateStudentId(cleanValue).then(function () {
          if (studentIsValid && studentPasswordInput.value) {
            validatePassword(cleanValue, studentPasswordInput.value);
          }
        });
      }, 250);
    });

    studentPasswordInput.addEventListener("input", function () {
      passwordIsValid = false;
      hidePreview();

      if (passwordTimer) {
        clearTimeout(passwordTimer);
      }

      const pw = this.value;
      if (!pw || !studentIsValid) {
        return;
      }

      passwordTimer = setTimeout(function () {
        validatePassword(studentIdInput.value, pw);
      }, 300);
    });

    studentForm.addEventListener("submit", async function (e) {
      e.preventDefault();

      if (isSubmitting) return;

      if (!studentIsValid) {
        showError(studentError, "Enter a valid 12-digit student ID.");
        return;
      }

      if (!studentPasswordInput.value) {
        showError(studentError, "Enter your password.");
        return;
      }

      isSubmitting = true;
      hideError(studentError);
      studentLoginBtn.disabled = true;
      studentLoginBtn.textContent = "Signing in...";

      try {
        const formData = new FormData(studentForm);
        const response = await fetch(studentForm.action, {
          method: "POST",
          body: formData,
          headers: { "X-Requested-With": "XMLHttpRequest" }
        });
        const data = await response.json();

        if (data.success) {
          window.location.href = data.redirect;
        } else {
          hidePreview();
          passwordIsValid = false;
          showError(studentError, data.message || "Login failed.");
          studentLoginBtn.disabled = false;
          studentLoginBtn.textContent = "Proceed to Vote";
          isSubmitting = false;
        }
      } catch (error) {
        hidePreview();
        passwordIsValid = false;
        showError(studentError, "Unable to log in right now.");
        studentLoginBtn.disabled = false;
        studentLoginBtn.textContent = "Proceed to Vote";
        isSubmitting = false;
      }
    });
  }

  if (adminForm) {
    adminForm.addEventListener("submit", function () {
      hideError(adminError);
    });
  }

  hidePreview();
  setStudentButtonState();
  switchTab("student");
});