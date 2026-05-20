document.addEventListener("DOMContentLoaded", function () {
  const state = {
    tab: "course",
    filterCourse: null,
    results: false,
    settings: false,
    showAdd: false,
    addPositionId: null,
    saving: false,
    savingSchedule: false,
    refreshTimer: null,
    isRefreshing: false,
    lastRefreshed: "",
    scheduleForm: {
      electionType: "course",
      courseCode: "",
      startDatetime: "",
      endDatetime: ""
    },
    scheduleFormOpenFor: null,
    editingScheduleId: null,
    courseScheduleFilter: "all",
    clearModal: null,
    clearing: false,
    confirmCreateSchedule: null,
    showHistoryModal: false,
    viewingAdminEmail: null,
    logTab: "course",
    viewingResult: null
  };

  const REFRESH_INTERVAL = 3000;

  const navButtons = document.querySelectorAll(".admin-nav-btn");
  const pageTitle = document.getElementById("pageTitle");
  const pageSubtitle = document.getElementById("pageSubtitle");
  const candidatePill = document.getElementById("candidatePill");
  const votePill = document.getElementById("votePill");
  const toggleElectionBtn = document.getElementById("toggleElectionBtn");
  const adminContent = document.getElementById("adminContent");
  const adminModalRoot = document.getElementById("adminModalRoot");

  function escapeHtml(value) {
    return String(value ?? "")
      .replaceAll("&", "&amp;")
      .replaceAll("<", "&lt;")
      .replaceAll(">", "&gt;")
      .replaceAll('"', "&quot;")
      .replaceAll("'", "&#039;");
  }

  function getInitials(name) {
    if (!name) return "NA";
    return name
      .trim()
      .split(/\s+/)
      .map(word => word.charAt(0))
      .join("")
      .toUpperCase()
      .slice(0, 2);
  }

  function yearShort(level) {
    const map = {
      1: "1st Year",
      2: "2nd Year",
      3: "3rd Year",
      4: "4th Year"
    };
    return map[level] || `${level} Year`;
  }

  function getPositions() {
    return ADMIN_APP_DATA.positions[state.tab] || [];
  }

  function getCandidatesByPosition(positionId) {
    const key = String(positionId);
    let list = (ADMIN_APP_DATA.candidates[state.tab] && ADMIN_APP_DATA.candidates[state.tab][key])
      ? ADMIN_APP_DATA.candidates[state.tab][key]
      : [];
    if (state.filterCourse) {
      list = list.filter(c => c.course === state.filterCourse);
    }
    return list;
  }

  function getVotesByPosition(positionId) {
    const key = String(positionId);
    return (ADMIN_APP_DATA.votes[state.tab] && ADMIN_APP_DATA.votes[state.tab][key])
      ? ADMIN_APP_DATA.votes[state.tab][key]
      : {};
  }

  function getTotalCandidates() {
    let total = 0;
    const candidateMap = ADMIN_APP_DATA.candidates[state.tab] || {};

    Object.keys(candidateMap).forEach(positionId => {
      total += candidateMap[positionId].length;
    });

    return total;
  }

  function getTotalVotes() {
    let total = 0;
    const voteMap = ADMIN_APP_DATA.votes[state.tab] || {};

    Object.keys(voteMap).forEach(positionId => {
      Object.keys(voteMap[positionId]).forEach(candidateId => {
        total += Number(voteMap[positionId][candidateId] || 0);
      });
    });

    return total;
  }

  function getCurrentElection() {
    return ADMIN_APP_DATA.elections[state.tab] || {
      electionId: 0,
      title: "",
      isOpen: false
    };
  }

  function renderSidebar() {
    navButtons.forEach(button => {
      const nav = button.dataset.nav;
      button.classList.remove("active");

      if (!state.results && !state.settings && nav === state.tab) {
        button.classList.add("active");
      }

      if (state.results && nav === "results") {
        button.classList.add("active");
      }

      if (state.settings && nav === "settings") {
        button.classList.add("active");
      }
    });
  }

  function renderHeader() {
    if (state.settings) {
      pageTitle.textContent = "Election Schedule";
      pageSubtitle.textContent = "Configure when voting opens and closes per department or for the Student Republic";
    } else if (state.results) {
      pageTitle.textContent = "Live Election Results";
      pageSubtitle.textContent = "Real-time vote tally across all positions";
    } else {
      pageTitle.textContent = state.tab === "course"
        ? "Course Council Election"
        : "SAC Student Republic Election";
      pageSubtitle.textContent = "Manage candidates and monitor elections";
    }

    const showActions = !state.settings;
    candidatePill.style.display = showActions ? "" : "none";
    votePill.style.display = showActions ? "" : "none";
    toggleElectionBtn.style.display = showActions ? "" : "none";

    candidatePill.textContent = `${getTotalCandidates()} Candidates`;
    votePill.textContent = `${getTotalVotes()} Votes`;

    const election = getCurrentElection();
    toggleElectionBtn.textContent = election.isOpen ? "● Voting Open" : "○ Voting Closed";
    toggleElectionBtn.style.background = election.isOpen ? "#059669" : "#7f1d1d";
  }

  function renderManagement() {
    const positions = getPositions();

    if (!positions.length) {
      adminContent.innerHTML = `
        <div class="admin-card">
          <div class="admin-empty-wrap">
            <p class="admin-empty-text">No positions found for this election type.</p>
          </div>
        </div>
      `;
      return;
    }

    let html = "";

    if (state.tab === "course") {
      const courses = (ADMIN_APP_DATA.courses || []).map(c => c.abbr);
      html += `
        <div class="admin-course-filter">
          <span class="admin-filter-label">Filter by Course:</span>
          <div class="admin-filter-btns">
            <button class="admin-filter-btn ${!state.filterCourse ? "active" : ""}" data-action="filter-course" data-course="">All</button>
            ${courses.map(abbr => `
              <button class="admin-filter-btn ${state.filterCourse === abbr ? "active" : ""}" data-action="filter-course" data-course="${escapeHtml(abbr)}">
                ${escapeHtml(abbr)}
              </button>
            `).join("")}
          </div>
        </div>
      `;
    }

    html += `<div class="admin-grid">`;

    positions.forEach(position => {
      const candidates = getCandidatesByPosition(position.id);

      html += `
        <div class="admin-card">
          <div class="admin-card-head">
            <div style="flex:1;">
              <h3 class="admin-card-title">${escapeHtml(position.title)}</h3>
              <p class="admin-card-desc">${escapeHtml(position.description || "")}</p>
              ${position.yearRestrict !== null ? `<span class="admin-year-tag">${escapeHtml(yearShort(position.yearRestrict))} Only</span>` : ""}
            </div>
            <span class="admin-count-badge">${candidates.length}</span>
          </div>

          <div class="admin-card-body">
      `;

      if (!candidates.length) {
        html += `
          <div class="admin-empty-wrap">
            <p class="admin-empty-text">No candidates yet</p>
          </div>
        `;
      } else {
        candidates.forEach(candidate => {
          html += `
            <div class="admin-candidate-row">
              <div class="admin-avatar">${escapeHtml(getInitials(candidate.name))}</div>
              <div class="admin-candidate-info">
                <div class="admin-candidate-name">${escapeHtml(candidate.name)}</div>
                <div class="admin-candidate-meta">
                  ${escapeHtml(candidate.course)}
                  ${candidate.partylist ? ` · ${escapeHtml(candidate.partylist)}` : ""}
                </div>
              </div>
              <button
                class="admin-delete-btn"
                data-action="delete-candidate"
                data-candidate-id="${candidate.id}"
                data-candidate-name="${escapeHtml(candidate.name)}"
              >×</button>
            </div>
          `;
        });
      }

      const lockedForAdd = state.tab === "republic"
        ? hasElectionStarted("republic", null)
        : (state.filterCourse ? hasElectionStarted("course", state.filterCourse) : false);

      html += `
          </div>

          ${lockedForAdd
            ? `<div class="admin-add-locked">🔒 Voting has started — adding candidates is disabled.</div>`
            : `<button
                class="admin-add-btn"
                data-action="open-add-modal"
                data-position-id="${position.id}"
              >
                + Add Candidate
              </button>`
          }
        </div>
      `;
    });

    html += `</div>`;
    adminContent.innerHTML = html;
  }

  function renderResults() {
    const positions = getPositions();
    const courses = (ADMIN_APP_DATA.courses || []).map(c => c.abbr);

    let html = `
      <div class="admin-results-tabs">
        <button class="admin-results-tab-btn ${state.tab === "course" ? "active" : ""}" data-action="results-tab" data-tab="course">
          Course Council
        </button>
        <button class="admin-results-tab-btn ${state.tab === "republic" ? "active" : ""}" data-action="results-tab" data-tab="republic">
          Student Republic
        </button>
      </div>

      ${state.tab === "course" ? `
        <div class="admin-course-filter">
          <span class="admin-filter-label">Filter by Course:</span>
          <div class="admin-filter-btns">
            <button class="admin-filter-btn ${!state.filterCourse ? "active" : ""}" data-action="filter-course" data-course="">All</button>
            ${courses.map(abbr => `
              <button class="admin-filter-btn ${state.filterCourse === abbr ? "active" : ""}" data-action="filter-course" data-course="${escapeHtml(abbr)}">
                ${escapeHtml(abbr)}
              </button>
            `).join("")}
          </div>
        </div>
      ` : ""}
    `;

    if (!positions.length) {
      html += `
        <div class="admin-card">
          <div class="admin-empty-wrap">
            <p class="admin-empty-text">No positions found for this election type.</p>
          </div>
        </div>
      `;
      adminContent.innerHTML = html;
      return;
    }

    html += `<div class="admin-results-wrap">`;

    positions.forEach(position => {
      const candidates = [...getCandidatesByPosition(position.id)];
      const positionVotes = getVotesByPosition(position.id);
      const totalVotes = Object.values(positionVotes).reduce((sum, value) => sum + Number(value || 0), 0);

      candidates.sort((a, b) => {
        const bVotes = Number(positionVotes[String(b.id)] || 0);
        const aVotes = Number(positionVotes[String(a.id)] || 0);

        if (bVotes !== aVotes) {
          return bVotes - aVotes;
        }

        return a.name.localeCompare(b.name);
      });

      html += `
        <div class="admin-result-card">
          <div class="admin-result-head">
            <h3 class="admin-result-title">${escapeHtml(position.title)}</h3>
            <span class="admin-result-total">${totalVotes} vote${totalVotes !== 1 ? "s" : ""}</span>
          </div>
      `;

      if (!candidates.length) {
        html += `<p class="admin-empty-text">No candidates</p>`;
      } else {
        candidates.forEach((candidate, index) => {
          const votes = Number(positionVotes[String(candidate.id)] || 0);
          const percent = totalVotes > 0 ? (votes / totalVotes) * 100 : 0;

          html += `
            <div class="admin-result-row">
              <span class="admin-rank ${index === 0 && votes > 0 ? "top" : ""}">${index + 1}</span>
              <div class="admin-avatar">${escapeHtml(getInitials(candidate.name))}</div>
              <div class="admin-candidate-info">
                <div class="admin-candidate-name">${escapeHtml(candidate.name)}</div>
                <div class="admin-candidate-meta">
                  ${escapeHtml(candidate.course)}
                  ${candidate.partylist ? ` · ${escapeHtml(candidate.partylist)}` : ""}
                </div>
              </div>
              <div class="admin-bar-wrap">
                <div class="admin-bar-bg">
                  <div class="admin-bar-fill ${index === 0 && votes > 0 ? "top" : ""}" style="width:${percent}%"></div>
                </div>
                <span class="admin-vote-text">${votes} (${percent.toFixed(1)}%)</span>
              </div>
            </div>
          `;
        });
      }

      html += `</div>`;
    });

    html += `</div>`;
    adminContent.innerHTML = html;
  }

  function formatScheduleDateTime(value) {
    if (!value) return "—";
    const dt = new Date(value.replace(" ", "T"));
    if (isNaN(dt.getTime())) return value;
    return dt.toLocaleString("en-US", {
      month: "short",
      day: "numeric",
      year: "numeric",
      hour: "numeric",
      minute: "2-digit",
      hour12: true
    });
  }

  function getScheduleStateLabel(schedule) {
    const now = Date.now();
    const start = new Date(schedule.startDatetime.replace(" ", "T")).getTime();
    const end = new Date(schedule.endDatetime.replace(" ", "T")).getTime();

    if (now < start) {
      return { label: "Pending", className: "sched-pending" };
    }
    if (now >= end) {
      return { label: "Ended", className: "sched-ended" };
    }
    return { label: "Open", className: "sched-open" };
  }

  function renderSettings() {
    const schedules = ADMIN_APP_DATA.schedules || { course: [], republic: [] };
    const courses = ADMIN_APP_DATA.courses || [];

    const courseFilterValue = state.courseScheduleFilter || "all";
    const filteredCourseSchedules = courseFilterValue === "all"
      ? schedules.course
      : (schedules.course || []).filter(s => String(s.courseCode || "") === String(courseFilterValue));

    const courseFilterOptions = [`<option value="all" ${courseFilterValue === "all" ? "selected" : ""}>All Departments</option>`].concat(
      courses.map(c => `<option value="${escapeHtml(c.code)}" ${courseFilterValue === c.code ? "selected" : ""}>${escapeHtml(c.abbr)}</option>`)
    ).join("");

    const courseFilterBar = `
      <div class="admin-sched-filterbar">
        <label class="admin-label admin-sched-filter-label" for="courseScheduleFilter">Filter by Department</label>
        <select id="courseScheduleFilter" class="admin-select admin-sched-filter-select" data-action="course-schedule-filter">
          ${courseFilterOptions}
        </select>
        ${courseFilterValue !== "all" ? `<span class="admin-sched-filter-count">${filteredCourseSchedules.length} match${filteredCourseSchedules.length === 1 ? "" : "es"}</span>` : ""}
      </div>
    `;

    let html = `
      <div class="admin-settings-wrap">
        <div class="admin-settings-card">
          <div class="admin-log-head">
            <div>
              <h3 class="admin-settings-title">Course Council Schedules</h3>
              <p class="admin-settings-desc">Configure when voting opens and closes per department.</p>
            </div>
            ${state.scheduleFormOpenFor === "course"
              ? ""
              : `<button class="admin-btn-primary admin-log-view-btn" data-action="open-schedule-form" data-type="course">+ Create Schedule</button>`
            }
          </div>
          ${state.scheduleFormOpenFor === "course" ? renderScheduleForm("course") : ""}
          ${courseFilterBar}
          ${
            (filteredCourseSchedules && filteredCourseSchedules.length) || courseFilterValue === "all"
              ? renderScheduleList(filteredCourseSchedules, "course")
              : `<p class="admin-empty-text">No schedules for the selected department yet.</p>`
          }
        </div>

        <div class="admin-settings-card">
          <div class="admin-log-head">
            <div>
              <h3 class="admin-settings-title">Student Republic Schedule</h3>
              <p class="admin-settings-desc">Configure the school-wide voting window.</p>
            </div>
            ${state.scheduleFormOpenFor === "republic"
              ? ""
              : `<button class="admin-btn-primary admin-log-view-btn" data-action="open-schedule-form" data-type="republic">+ Create Schedule</button>`
            }
          </div>
          ${state.scheduleFormOpenFor === "republic" ? renderScheduleForm("republic") : ""}
          ${renderScheduleList(schedules.republic, "republic")}
        </div>

        <div class="admin-settings-card">
          <h3 class="admin-settings-title">Election Log</h3>
          <p class="admin-settings-desc">Browse completed elections and review their final results.</p>
          ${renderElectionLog()}
        </div>

        <div class="admin-settings-card">
          <div class="admin-log-head">
            <div>
              <h3 class="admin-settings-title">Deletion Log</h3>
              <p class="admin-settings-desc">Tracks every time an admin clears the candidate list. Includes confirmation code, admin email, and timestamp.</p>
            </div>
            <button class="admin-btn-ghost admin-log-view-btn" data-action="open-history-modal">
              View History (${(ADMIN_APP_DATA.clearLogs || []).length})
            </button>
          </div>
          ${renderClearLogsPreview(ADMIN_APP_DATA.clearLogs || [])}
        </div>
      </div>
    `;

    adminContent.innerHTML = html;
  }

  function buildClearLogRow(log, options) {
    options = options || {};
    const showAction = options.showAction !== false;
    const target = log.electionCode === "republic"
      ? "All Students"
      : (log.courseAbbr || "—");
    const electionLabel = log.electionCode === "republic" ? "Student Republic" : "Course Council";
    const email = log.adminEmail || "";

    const actionCell = showAction
      ? `<td>${email
          ? `<button class="admin-log-action-btn" data-action="view-admin-deletions" data-admin-email="${escapeHtml(email)}">View</button>`
          : `<span class="admin-log-sub">—</span>`
        }</td>`
      : "";

    return `
      <tr>
        <td>${escapeHtml(formatScheduleDateTime(log.clearedAt))}</td>
        <td><strong>${escapeHtml(email || "—")}</strong><br><span class="admin-log-sub">${escapeHtml(log.adminUsername || "")}</span></td>
        <td>${escapeHtml(electionLabel)}<br><span class="admin-log-sub">${escapeHtml(target)}</span></td>
        <td>${log.clearedCount}</td>
        <td><code class="admin-log-code">${escapeHtml(log.confirmationCode || "")}</code></td>
        ${actionCell}
      </tr>
    `;
  }

  function buildClearLogsTable(logs, options) {
    options = options || {};
    const showAction = options.showAction !== false;
    const rows = logs.map(log => buildClearLogRow(log, { showAction })).join("");

    return `
      <table class="admin-sched-table">
        <thead>
          <tr>
            <th>When</th>
            <th>Deleted By (Email)</th>
            <th>Scope</th>
            <th>Cleared</th>
            <th>Confirmation Code</th>
            ${showAction ? `<th>Action</th>` : ""}
          </tr>
        </thead>
        <tbody>${rows}</tbody>
      </table>
    `;
  }

  function renderClearLogsPreview(logs) {
    if (!logs.length) {
      return `<p class="admin-empty-text">No deletions recorded yet.</p>`;
    }

    const recent = logs.slice(0, 3);
    const moreCount = logs.length - recent.length;

    return `
      ${buildClearLogsTable(recent, { showAction: false })}
      ${moreCount > 0
        ? `<p class="admin-log-more">+${moreCount} earlier deletion${moreCount === 1 ? "" : "s"} — open <strong>View History</strong> to see all.</p>`
        : ""
      }
    `;
  }

  function getCompletedSchedules(electionCode) {
    const list = (ADMIN_APP_DATA.schedules && ADMIN_APP_DATA.schedules[electionCode]) || [];
    const now = Date.now();
    return list.filter(s => {
      if (!s.endDatetime) return false;
      const endMs = new Date(s.endDatetime.replace(" ", "T")).getTime();
      return !isNaN(endMs) && endMs <= now;
    });
  }

  function countBallotsForSchedule(electionCode, courseAbbr) {
    const candidatesByPos = (ADMIN_APP_DATA.candidates && ADMIN_APP_DATA.candidates[electionCode]) || {};
    const votesByPos = (ADMIN_APP_DATA.votes && ADMIN_APP_DATA.votes[electionCode]) || {};
    const positionTotals = {};

    Object.keys(candidatesByPos).forEach(posKey => {
      const candidates = candidatesByPos[posKey] || [];
      const filtered = electionCode === "course"
        ? candidates.filter(c => c.course === courseAbbr)
        : candidates;
      const posVotes = votesByPos[posKey] || {};
      let total = 0;
      filtered.forEach(c => {
        total += Number(posVotes[String(c.id)] || 0);
      });
      positionTotals[posKey] = total;
    });

    let max = 0;
    Object.values(positionTotals).forEach(v => { if (v > max) max = v; });
    return max;
  }

  function renderElectionLog() {
    const tab = state.logTab;
    const courseList = getCompletedSchedules("course");
    const republicList = getCompletedSchedules("republic");
    const list = tab === "course" ? courseList : republicList;

    const tabsHtml = `
      <div class="admin-results-tabs" style="margin-top:6px;margin-bottom:14px;">
        <button class="admin-results-tab-btn ${tab === "course" ? "active" : ""}" data-action="log-tab" data-tab="course">
          Course Council (${courseList.length})
        </button>
        <button class="admin-results-tab-btn ${tab === "republic" ? "active" : ""}" data-action="log-tab" data-tab="republic">
          Student Republic (${republicList.length})
        </button>
      </div>
    `;

    if (!list.length) {
      return `${tabsHtml}<p class="admin-empty-text">No completed ${tab === "course" ? "Course Council" : "Student Republic"} elections yet.</p>`;
    }

    const rows = list.map(schedule => {
      const target = tab === "republic" ? "All Students" : (schedule.courseAbbr || "—");
      const courseAbbr = schedule.courseAbbr || "";
      return `
        <tr>
          <td><strong>${escapeHtml(target)}</strong></td>
          <td>${escapeHtml(formatScheduleDateTime(schedule.startDatetime))}</td>
          <td>${escapeHtml(formatScheduleDateTime(schedule.endDatetime))}</td>
          <td>
            <button
              class="admin-log-action-btn"
              data-action="view-election-result"
              data-election-code="${escapeHtml(tab)}"
              data-course-abbr="${escapeHtml(courseAbbr)}"
              data-schedule-id="${schedule.scheduleId}"
            >View Result</button>
          </td>
        </tr>
      `;
    }).join("");

    return `
      ${tabsHtml}
      <table class="admin-sched-table">
        <thead>
          <tr>
            <th>Scope</th>
            <th>Started</th>
            <th>Ended</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>${rows}</tbody>
      </table>
    `;
  }

  function renderResultModal() {
    const ctx = state.viewingResult;
    if (!ctx) return "";

    const electionCode = ctx.electionCode;
    const scopeLabel = electionCode === "republic" ? "All Students" : (ctx.courseAbbr || "—");
    const electionLabel = electionCode === "republic" ? "Student Republic" : "Course Council";

    let bodyHtml;
    let countLabel;
    let dateLabel = "—";

    if (ctx.loading) {
      bodyHtml = `<p class="admin-empty-text" style="padding:24px 0;">Loading results…</p>`;
      countLabel = "Loading";
    } else if (ctx.error) {
      bodyHtml = `<p class="admin-empty-text" style="padding:24px 0;color:var(--maroon);">${escapeHtml(ctx.error)}</p>`;
      countLabel = "Error";
    } else {
      const data = ctx.data;
      dateLabel = data.schedule.endDatetime ? formatScheduleDateTime(data.schedule.endDatetime) : "—";
      countLabel = `${data.totalBallots} ballot${data.totalBallots === 1 ? "" : "s"}`;

      const positions = data.positions || [];

      const sections = positions.map(position => {
        const posKey = String(position.id);
        const candidates = data.candidates[posKey] || [];

        const ranked = candidates
          .map(c => ({
            ...c,
            voteCount: Number(data.votes[String(c.id)] || 0)
          }))
          .sort((a, b) => b.voteCount - a.voteCount);

        const totalVotes = ranked.reduce((sum, r) => sum + r.voteCount, 0);
        const topVotes = ranked.length ? ranked[0].voteCount : 0;
        const hasWinner = topVotes > 0;
        const tieCount = ranked.filter(r => r.voteCount === topVotes && hasWinner).length;

        const rows = ranked.length
          ? ranked.map((c, i) => {
              const isTop = hasWinner && c.voteCount === topVotes;
              const tag = isTop
                ? (tieCount > 1 ? `<span class="admin-result-tag tie">Tie</span>` : `<span class="admin-result-tag winner">Winner</span>`)
                : "";
              const pct = totalVotes > 0 ? ((c.voteCount / totalVotes) * 100).toFixed(1) : "0.0";
              return `
                <tr>
                  <td style="width:38px;color:#a09a94;">${i + 1}</td>
                  <td>
                    <strong>${escapeHtml(c.name)}</strong>
                    ${c.partylist ? `<br><span class="admin-log-sub">${escapeHtml(c.partylist)}</span>` : ""}
                  </td>
                  <td>${escapeHtml(c.course || "")}</td>
                  <td>${c.voteCount} <span class="admin-log-sub">(${pct}%)</span></td>
                  <td>${tag}</td>
                </tr>
              `;
            }).join("")
          : `<tr><td colspan="5" class="admin-empty-text" style="padding:14px 0;">No candidates recorded for this position.</td></tr>`;

        return `
          <div class="admin-result-section">
            <div class="admin-result-section-head">
              <h4 class="admin-result-pos">${escapeHtml(position.title)}</h4>
              <span class="admin-result-total">${totalVotes} vote${totalVotes === 1 ? "" : "s"}</span>
            </div>
            <table class="admin-sched-table">
              <thead>
                <tr><th>#</th><th>Candidate</th><th>Course</th><th>Votes</th><th>Result</th></tr>
              </thead>
              <tbody>${rows}</tbody>
            </table>
          </div>
        `;
      }).join("");

      bodyHtml = sections || `<p class="admin-empty-text" style="padding:24px 0;">No positions found.</p>`;
    }

    return `
      <div class="admin-modal-overlay" data-action="result-overlay">
        <div class="admin-modal admin-modal-wide">
          <div class="admin-modal-handle"></div>
          <div class="admin-modal-content">
            <div class="admin-history-head">
              <div>
                <h3 class="admin-modal-title">${escapeHtml(electionLabel)} Result</h3>
                <p class="admin-modal-subtitle">Scope: <strong>${escapeHtml(scopeLabel)}</strong> · Ended ${escapeHtml(dateLabel)}</p>
              </div>
              <span class="admin-history-count">${escapeHtml(countLabel)}</span>
            </div>

            <div class="admin-history-body">
              ${bodyHtml}
            </div>

            <div class="admin-modal-actions">
              <button class="admin-btn-ghost" data-action="close-result-modal">Close</button>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  async function fetchElectionResult(scheduleId) {
    try {
      const response = await fetch(`admin_election_log_result.php?schedule_id=${encodeURIComponent(scheduleId)}&_=${Date.now()}`);
      const data = await response.json();
      if (!state.viewingResult || Number(state.viewingResult.scheduleId) !== Number(scheduleId)) {
        return;
      }
      if (!data.success) {
        state.viewingResult.loading = false;
        state.viewingResult.error = data.message || "Unable to load result.";
      } else {
        state.viewingResult.loading = false;
        state.viewingResult.data = data;
      }
      renderModal();
    } catch (err) {
      if (!state.viewingResult || Number(state.viewingResult.scheduleId) !== Number(scheduleId)) {
        return;
      }
      state.viewingResult.loading = false;
      state.viewingResult.error = "Unable to load result right now.";
      renderModal();
    }
  }

  function renderHistoryModal() {
    const allLogs = ADMIN_APP_DATA.clearLogs || [];
    const filterEmail = state.viewingAdminEmail;

    const filteredLogs = filterEmail
      ? allLogs.filter(log => (log.adminEmail || "").toLowerCase() === filterEmail.toLowerCase())
      : allLogs;

    const title = filterEmail ? "Deletions by Admin" : "Deletion History";
    const subtitle = filterEmail
      ? `All candidate-clear actions performed by <strong>${escapeHtml(filterEmail)}</strong>.`
      : "Complete record of every candidate-clear action across all elections.";

    const countLabel = `${filteredLogs.length} record${filteredLogs.length === 1 ? "" : "s"}`;

    const body = filteredLogs.length
      ? buildClearLogsTable(filteredLogs, { showAction: !filterEmail })
      : `<p class="admin-empty-text" style="padding:24px 0;">No deletions recorded ${filterEmail ? "for this admin" : "yet"}.</p>`;

    const backButton = filterEmail
      ? `<button class="admin-btn-ghost" data-action="back-to-all-history">← Back to All</button>`
      : "";

    return `
      <div class="admin-modal-overlay" data-action="history-overlay">
        <div class="admin-modal admin-modal-wide">
          <div class="admin-modal-handle"></div>
          <div class="admin-modal-content">
            <div class="admin-history-head">
              <div>
                <h3 class="admin-modal-title">${escapeHtml(title)}</h3>
                <p class="admin-modal-subtitle">${subtitle}</p>
              </div>
              <span class="admin-history-count">${countLabel}</span>
            </div>

            <div class="admin-history-body">
              ${body}
            </div>

            <div class="admin-modal-actions">
              ${backButton}
              <button class="admin-btn-ghost" data-action="close-history-modal">Close</button>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  function renderScheduleForm(electionCode) {
    const courses = ADMIN_APP_DATA.courses || [];
    const form = state.scheduleForm;
    const isEditing = !!state.editingScheduleId;
    const submitLabel = state.savingSchedule
      ? (isEditing ? "Saving…" : "Creating…")
      : (isEditing ? "Save Schedule" : "Create Schedule");

    const courseOptions = ['<option value="">Select department…</option>'].concat(
      courses.map(c => `<option value="${c.code}" ${form.courseCode === c.code ? "selected" : ""}>${escapeHtml(c.abbr)}</option>`)
    ).join("");

    const departmentField = electionCode === "course"
      ? `
        <div>
          <label class="admin-label">Department</label>
          <select class="admin-select" data-action="schedule-course" ${isEditing ? "disabled" : ""}>
            ${courseOptions}
          </select>
        </div>
      `
      : "";

    return `
      <div class="admin-schedule-form">
        <div class="admin-schedule-form-head">
          <strong>${isEditing ? "Edit Schedule" : "New Schedule"}</strong>
          <button class="admin-schedule-form-close" data-action="cancel-schedule-form" title="Cancel">×</button>
        </div>
        <div class="admin-settings-grid">
          ${departmentField}
          <div>
            <label class="admin-label">Start Date / Time</label>
            <input type="datetime-local" class="admin-input" data-action="schedule-start" value="${escapeHtml(form.startDatetime)}">
          </div>
          <div>
            <label class="admin-label">End Date / Time</label>
            <input type="datetime-local" class="admin-input" data-action="schedule-end" value="${escapeHtml(form.endDatetime)}">
          </div>
        </div>
        <div class="admin-settings-actions">
          <button class="admin-btn-ghost" data-action="cancel-schedule-form">Cancel</button>
          <button class="admin-btn-primary" data-action="save-schedule" ${state.savingSchedule ? "disabled" : ""}>
            ${submitLabel}
          </button>
        </div>
      </div>
    `;
  }

  function renderScheduleList(list, type) {
    if (!list || !list.length) {
      return `<p class="admin-empty-text">No schedule set yet.</p>`;
    }

    let rows = "";
    list.forEach(schedule => {
      const stateInfo = getScheduleStateLabel(schedule);
      const target = type === "republic"
        ? "All Students"
        : (schedule.courseAbbr || "—");
      const courseCode = schedule.courseCode || "";
      const isEnded = stateInfo.label === "Ended";

      const tallyUrl = `admin_print_tally.php?schedule_id=${encodeURIComponent(schedule.scheduleId)}`;

      rows += `
        <tr>
          <td><strong>${escapeHtml(target)}</strong></td>
          <td>${escapeHtml(formatScheduleDateTime(schedule.startDatetime))}</td>
          <td>${escapeHtml(formatScheduleDateTime(schedule.endDatetime))}</td>
          <td><span class="admin-sched-tag ${stateInfo.className}">${stateInfo.label}</span></td>
          <td class="admin-sched-actions">
            <a class="admin-sched-btn" href="${tallyUrl}" target="_blank">🖨 Print Tally</a>
            <button class="admin-sched-btn" data-action="edit-schedule" data-type="${type}" data-schedule-id="${schedule.scheduleId}">Edit</button>
            <button class="admin-sched-btn admin-sched-del" data-action="delete-schedule" data-schedule-id="${schedule.scheduleId}">Delete</button>
            ${isEnded ? `<button class="admin-sched-btn admin-sched-clear" data-action="open-clear-modal" data-type="${type}" data-course-code="${escapeHtml(courseCode)}" data-target="${escapeHtml(target)}">⚠ Clear Candidates</button>` : ""}
          </td>
        </tr>
      `;
    });

    return `
      <table class="admin-sched-table">
        <thead>
          <tr>
            <th>Group</th>
            <th>Starts</th>
            <th>Ends</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>${rows}</tbody>
      </table>
    `;
  }

  function generateConfirmationCode() {
    const digits = String(Math.floor(1000 + Math.random() * 9000));
    return "DELETE" + digits;
  }

  function hasElectionStarted(electionCode, courseAbbr) {
    const list = (ADMIN_APP_DATA.schedules && ADMIN_APP_DATA.schedules[electionCode]) || [];
    const now = Date.now();

    let match = null;
    if (electionCode === "republic") {
      match = list.find(s => !s.courseAbbr) || null;
    } else {
      if (!courseAbbr) return false;
      match = list.find(s => s.courseAbbr === courseAbbr) || null;
    }

    if (!match || !match.startDatetime) return false;
    const startMs = new Date(match.startDatetime.replace(" ", "T")).getTime();
    return !isNaN(startMs) && startMs <= now;
  }

  function renderClearModal() {
    if (!state.clearModal) return "";

    const m = state.clearModal;
    const scope = m.type === "republic" ? "Student Republic (All Students)" : `Course Council — ${m.target}`;

    return `
      <div class="admin-modal-overlay" data-action="clear-overlay">
        <div class="admin-modal admin-modal-danger">
          <div class="admin-modal-handle"></div>
          <div class="admin-modal-content">
            <h3 class="admin-modal-title" style="color:#dc2626;">⚠ Clear Candidates</h3>
            <p class="admin-modal-subtitle">
              You are about to <strong>permanently delete all candidates</strong> and their votes for:
              <br><strong style="color:#7f1d1d;">${escapeHtml(scope)}</strong>
            </p>

            <div class="admin-clear-warning">
              This cannot be undone. Make sure you have <strong>printed the tally</strong> first.
            </div>

            <label class="admin-label" style="margin-top:18px;">Confirmation Code</label>
            <p class="admin-clear-code-hint">Type the code below exactly to continue:</p>
            <div class="admin-clear-code-show">${escapeHtml(m.expectedCode)}</div>
            <input type="text" class="admin-input" id="clearConfirmInput" placeholder="Re-type the confirmation code" autocomplete="off" style="margin-top:8px; text-transform:uppercase; letter-spacing:2px;">

            <label class="admin-label" style="margin-top:16px;">Your Admin Password</label>
            <input type="password" class="admin-input" id="clearPasswordInput" placeholder="Enter your password" autocomplete="off">

            <div class="admin-modal-actions">
              <button class="admin-btn-ghost" data-action="close-clear-modal">Cancel</button>
              <button class="admin-btn-danger" data-action="confirm-clear" ${state.clearing ? "disabled" : ""}>
                ${state.clearing ? "Clearing…" : "Confirm & Clear"}
              </button>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  function renderConfirmCreateScheduleModal() {
    if (!state.confirmCreateSchedule) return "";
    const c = state.confirmCreateSchedule;
    return `
      <div class="admin-modal-overlay" data-action="confirm-create-overlay">
        <div class="admin-modal">
          <div class="admin-modal-handle"></div>
          <div class="admin-modal-content">
            <h3 class="admin-modal-title">Create Schedule?</h3>
            <p class="admin-modal-subtitle">
              Please review the details before confirming. Voting will open and close at the times below.
            </p>

            <div style="margin-top:18px; padding:14px 16px; background:#fef3c7; border:1px solid #fcd34d; border-radius:10px; line-height:1.7;">
              <div><strong>Scope:</strong> ${escapeHtml(c.scopeLabel)}</div>
              <div><strong>Starts:</strong> ${escapeHtml(formatScheduleDateTime(c.startDatetime))}</div>
              <div><strong>Ends:</strong> ${escapeHtml(formatScheduleDateTime(c.endDatetime))}</div>
            </div>

            <div class="admin-modal-actions">
              <button class="admin-btn-ghost" data-action="cancel-confirm-create">Cancel</button>
              <button class="admin-btn-primary" data-action="confirm-create-schedule" ${state.savingSchedule ? "disabled" : ""}>
                ${state.savingSchedule ? "Creating…" : "Yes, Create Schedule"}
              </button>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  function renderModal() {
    if (state.viewingResult) {
      adminModalRoot.innerHTML = renderResultModal();
      return;
    }

    if (state.showHistoryModal) {
      adminModalRoot.innerHTML = renderHistoryModal();
      return;
    }

    if (state.clearModal) {
      adminModalRoot.innerHTML = renderClearModal();
      return;
    }

    if (state.confirmCreateSchedule) {
      adminModalRoot.innerHTML = renderConfirmCreateScheduleModal();
      return;
    }

    if (!state.showAdd || !state.addPositionId) {
      adminModalRoot.innerHTML = "";
      return;
    }

    const position = getPositions().find(item => Number(item.id) === Number(state.addPositionId));
    const courses = ADMIN_APP_DATA.courses || [];
    const filterCourse = state.filterCourse || "";
    const lockedCourse = filterCourse
      ? courses.find(c => c.abbr === filterCourse) || null
      : null;
    const defaultCode = courses.length ? courses[0].code : "";

    const courseOptionsHtml = courses.map(course => {
      const isSelected = course.code === defaultCode ? " selected" : "";
      return `<option value="${course.code}"${isSelected}>${escapeHtml(course.abbr)}</option>`;
    }).join("");

    const courseField = lockedCourse
      ? `<input type="hidden" id="candidateCourse" value="${escapeHtml(lockedCourse.code)}">
         <p class="admin-modal-subtitle" style="margin-top:14px;">Department: <strong>${escapeHtml(lockedCourse.abbr)}</strong></p>`
      : `<label class="admin-label" style="margin-top:16px;">Course</label>
         <select class="admin-select" id="candidateCourse">${courseOptionsHtml}</select>`;

    adminModalRoot.innerHTML = `
      <div class="admin-modal-overlay">
        <div class="admin-modal">
          <div class="admin-modal-handle"></div>
          <div class="admin-modal-content">
            <h3 class="admin-modal-title">Add Candidate</h3>
            <p class="admin-modal-subtitle">Position: <strong>${escapeHtml(position ? position.title : "")}</strong></p>

            <div style="margin-top:20px;">
              <label class="admin-label">Full Name *</label>
              <input type="text" class="admin-input" id="candidateName" placeholder="Candidate's full name">

              ${courseField}

              <label class="admin-label" style="margin-top:16px;">Partylist <span style="font-weight:400;color:#a09a94;">(optional)</span></label>
              <input type="text" class="admin-input" id="candidateParty" placeholder="e.g. United Students Alliance">

              <label class="admin-label" style="margin-top:16px;">Campaign Motto <span style="font-weight:400;color:#a09a94;">(optional)</span></label>
              <input type="text" class="admin-input" id="candidateMotto" placeholder="Short campaign motto">
            </div>

            <div class="admin-modal-actions">
              <button class="admin-btn-ghost" data-action="close-modal">Cancel</button>
              <button class="admin-btn-primary" data-action="save-candidate">${state.saving ? "Saving..." : "Add Candidate"}</button>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  function startAutoRefresh() {
    if (state.refreshTimer) {
      return;
    }

    fetchLiveResults();
    state.refreshTimer = setInterval(fetchLiveResults, REFRESH_INTERVAL);
  }

  function stopAutoRefresh() {
    if (state.refreshTimer) {
      clearInterval(state.refreshTimer);
      state.refreshTimer = null;
    }
  }

  async function fetchLiveResults() {
    if (state.isRefreshing) {
      return;
    }

    state.isRefreshing = true;

    if (state.results) {
      renderResults();
    }

    try {
      const response = await fetch(`admin_live_result.php?_=${Date.now()}`);
      const data = await response.json();

      if (data.success) {
        ADMIN_APP_DATA.elections = data.elections;
        ADMIN_APP_DATA.candidates = data.candidates;
        ADMIN_APP_DATA.votes = data.votes;
        state.lastRefreshed = data.refreshedAt || "";
      }
    } catch (error) {
      console.warn("Live refresh failed.");
    }

    state.isRefreshing = false;

    if (state.results) {
      renderHeader();
      renderResults();
    }
  }

  function render() {
    renderSidebar();
    renderHeader();

    if (state.settings) {
      stopAutoRefresh();
      renderSettings();
    } else if (state.results) {
      renderResults();
      startAutoRefresh();
    } else {
      stopAutoRefresh();
      renderManagement();
    }

    renderModal();
  }

  async function saveCandidate() {
    if (state.saving) {
      return;
    }

    const nameInput = document.getElementById("candidateName");
    const courseInput = document.getElementById("candidateCourse");
    const partyInput = document.getElementById("candidateParty");
    const mottoInput = document.getElementById("candidateMotto");

    const fullName = nameInput ? nameInput.value.trim() : "";
    const courseCode = courseInput ? courseInput.value : "";
    const partylist = partyInput ? partyInput.value.trim() : "";
    const motto = mottoInput ? mottoInput.value.trim() : "";

    if (!fullName) {
      alert("Please enter the candidate's full name.");
      return;
    }

    state.saving = true;
    renderModal();

    try {
      const params = new URLSearchParams();
      params.append("election_type", state.tab);
      params.append("position_id", String(state.addPositionId));
      params.append("name", fullName);
      params.append("course_code", courseCode);
      params.append("partylist", partylist);
      params.append("motto", motto);

      const response = await fetch("admin_add_candidate.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded"
        },
        body: params.toString()
      });

      const data = await response.json();

      if (!data.success) {
        alert(data.message || "Unable to add candidate.");
        state.saving = false;
        renderModal();
        return;
      }

      const key = String(state.addPositionId);

      if (!ADMIN_APP_DATA.candidates[state.tab][key]) {
        ADMIN_APP_DATA.candidates[state.tab][key] = [];
      }

      ADMIN_APP_DATA.candidates[state.tab][key].push(data.candidate);

      if (!ADMIN_APP_DATA.votes[state.tab][key]) {
        ADMIN_APP_DATA.votes[state.tab][key] = {};
      }

      ADMIN_APP_DATA.votes[state.tab][key][String(data.candidate.id)] = 0;

      state.saving = false;
      state.showAdd = false;
      state.addPositionId = null;

      render();
      alert("Candidate added successfully.");
    } catch (error) {
      state.saving = false;
      renderModal();
      alert("Unable to add candidate right now.");
    }
  }

  async function deleteCandidate(candidateId, candidateName) {
    const confirmed = confirm(`Delete candidate "${candidateName}"?`);
    if (!confirmed) {
      return;
    }

    try {
      const params = new URLSearchParams();
      params.append("candidate_id", String(candidateId));

      const response = await fetch("admin_delete_candidate.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded"
        },
        body: params.toString()
      });

      const data = await response.json();

      if (!data.success) {
        alert(data.message || "Unable to delete candidate.");
        return;
      }

      Object.keys(ADMIN_APP_DATA.candidates[state.tab] || {}).forEach(positionId => {
        ADMIN_APP_DATA.candidates[state.tab][positionId] =
          ADMIN_APP_DATA.candidates[state.tab][positionId].filter(candidate => Number(candidate.id) !== Number(candidateId));

        if (ADMIN_APP_DATA.votes[state.tab][positionId]) {
          delete ADMIN_APP_DATA.votes[state.tab][positionId][String(candidateId)];
        }
      });

      render();
      alert("Candidate deleted successfully.");
    } catch (error) {
      alert("Unable to delete candidate right now.");
    }
  }

  async function saveSchedule() {
    if (state.savingSchedule) return;

    const form = state.scheduleForm;

    if (!form.electionType) {
      alert("Please choose an election type.");
      return;
    }
    if (form.electionType === "course" && !form.courseCode) {
      alert("Please choose a department.");
      return;
    }
    if (!form.startDatetime || !form.endDatetime) {
      alert("Please pick start and end date/time.");
      return;
    }
    if (new Date(form.endDatetime) <= new Date(form.startDatetime)) {
      alert("End date/time must be after start date/time.");
      return;
    }

    const isEditing = !!state.editingScheduleId;
    if (!isEditing) {
      const scopeLabel = form.electionType === "course"
        ? ((ADMIN_APP_DATA.courses || []).find(c => c.code === form.courseCode)?.abbr || form.courseCode)
        : "Student Republic (All Students)";
      state.confirmCreateSchedule = {
        scopeLabel: scopeLabel,
        startDatetime: form.startDatetime,
        endDatetime: form.endDatetime
      };
      renderModal();
      return;
    }

    performSaveSchedule();
  }

  async function performSaveSchedule() {
    if (state.savingSchedule) return;
    const form = state.scheduleForm;

    state.confirmCreateSchedule = null;
    renderModal();
    state.savingSchedule = true;
    renderSettings();

    try {
      const params = new URLSearchParams();
      params.append("election_type", form.electionType);
      if (form.electionType === "course") {
        params.append("course_code", form.courseCode);
      }
      params.append("start_datetime", form.startDatetime.replace("T", " ") + ":00");
      params.append("end_datetime", form.endDatetime.replace("T", " ") + ":00");
      if (state.editingScheduleId) {
        params.append("schedule_id", String(state.editingScheduleId));
      }

      const response = await fetch("admin_save_schedule.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: params.toString()
      });

      const data = await response.json();
      state.savingSchedule = false;

      if (!data.success) {
        alert(data.message || "Unable to save schedule.");
        renderSettings();
        return;
      }

      await refreshSchedules();
      const wasEditing = !!state.editingScheduleId;
      state.scheduleForm = { electionType: form.electionType, courseCode: "", startDatetime: "", endDatetime: "" };
      state.scheduleFormOpenFor = null;
      state.editingScheduleId = null;
      renderSettings();
      alert(wasEditing ? "Schedule updated." : "Schedule created.");
    } catch (error) {
      state.savingSchedule = false;
      renderSettings();
      alert("Unable to save schedule right now.");
    }
  }

  async function deleteSchedule(scheduleId) {
    if (!confirm("Delete this schedule?")) return;

    try {
      const params = new URLSearchParams();
      params.append("schedule_id", String(scheduleId));

      const response = await fetch("admin_delete_schedule.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: params.toString()
      });

      const data = await response.json();

      if (!data.success) {
        alert(data.message || "Unable to delete schedule.");
        return;
      }

      await refreshSchedules();
      renderSettings();
    } catch (error) {
      alert("Unable to delete schedule right now.");
    }
  }

  async function refreshSchedules() {
    try {
      const response = await fetch(`admin_live_result.php?_=${Date.now()}`);
      const data = await response.json();
      if (data.success) {
        if (data.schedules) ADMIN_APP_DATA.schedules = data.schedules;
        if (data.clearLogs) ADMIN_APP_DATA.clearLogs = data.clearLogs;
        if (data.candidates) ADMIN_APP_DATA.candidates = data.candidates;
        if (data.votes) ADMIN_APP_DATA.votes = data.votes;
      }
    } catch (error) {
      // ignore
    }
  }

  function openClearModal(type, courseCode, target) {
    state.clearModal = {
      type: type,
      courseCode: courseCode || "",
      target: target,
      expectedCode: generateConfirmationCode()
    };
    renderModal();
  }

  function closeClearModal() {
    state.clearModal = null;
    state.clearing = false;
    renderModal();
  }

  async function confirmClear() {
    if (!state.clearModal || state.clearing) return;

    const codeInput = document.getElementById("clearConfirmInput");
    const passwordInput = document.getElementById("clearPasswordInput");
    const typedCode = codeInput ? codeInput.value.trim().toUpperCase() : "";
    const password = passwordInput ? passwordInput.value : "";

    if (typedCode !== state.clearModal.expectedCode.toUpperCase()) {
      alert("Confirmation code does not match.");
      return;
    }
    if (!password) {
      alert("Please enter your admin password.");
      return;
    }

    state.clearing = true;
    renderModal();

    try {
      const params = new URLSearchParams();
      params.append("election_type", state.clearModal.type);
      if (state.clearModal.type === "course") {
        params.append("course_code", state.clearModal.courseCode);
      }
      params.append("confirmation_code", typedCode);
      params.append("expected_code", state.clearModal.expectedCode);
      params.append("password", password);

      const response = await fetch("admin_clear_candidates.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: params.toString()
      });

      const data = await response.json();
      state.clearing = false;

      if (!data.success) {
        alert(data.message || "Unable to clear candidates.");
        renderModal();
        return;
      }

      await refreshSchedules();
      closeClearModal();
      renderSettings();
      alert(data.message || "Candidates cleared.");
    } catch (error) {
      state.clearing = false;
      renderModal();
      alert("Unable to clear candidates right now.");
    }
  }

  function loadScheduleIntoForm(type, scheduleId) {
    const list = (ADMIN_APP_DATA.schedules && ADMIN_APP_DATA.schedules[type]) || [];
    const schedule = list.find(s => Number(s.scheduleId) === Number(scheduleId));
    if (!schedule) return;

    state.scheduleForm = {
      electionType: type,
      courseCode: schedule.courseCode || "",
      startDatetime: (schedule.startDatetime || "").replace(" ", "T").slice(0, 16),
      endDatetime: (schedule.endDatetime || "").replace(" ", "T").slice(0, 16)
    };
    state.scheduleFormOpenFor = type;
    state.editingScheduleId = Number(scheduleId);
    renderSettings();
  }

  function openScheduleForm(type) {
    state.scheduleForm = {
      electionType: type,
      courseCode: "",
      startDatetime: "",
      endDatetime: ""
    };
    state.scheduleFormOpenFor = type;
    state.editingScheduleId = null;
    renderSettings();
  }

  function closeScheduleForm() {
    state.scheduleForm = {
      electionType: state.scheduleForm.electionType || "course",
      courseCode: "",
      startDatetime: "",
      endDatetime: ""
    };
    state.scheduleFormOpenFor = null;
    state.editingScheduleId = null;
    renderSettings();
  }

  async function toggleElectionStatus() {
    try {
      const params = new URLSearchParams();
      params.append("election_type", state.tab);

      const response = await fetch("admin_toggle_election.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded"
        },
        body: params.toString()
      });

      const data = await response.json();

      if (!data.success) {
        alert(data.message || "Unable to update election status.");
        return;
      }

      ADMIN_APP_DATA.elections[state.tab].isOpen = !!data.isOpen;
      renderHeader();
    } catch (error) {
      alert("Unable to update election status right now.");
    }
  }

  navButtons.forEach(button => {
    button.addEventListener("click", function () {
      const nav = this.dataset.nav;

      if (nav === "results") {
        state.results = true;
        state.settings = false;
        state.filterCourse = null;
      } else if (nav === "settings") {
        state.settings = true;
        state.results = false;
      } else {
        state.tab = nav;
        state.results = false;
        state.settings = false;
        state.filterCourse = null;
      }

      render();
    });
  });

  toggleElectionBtn.addEventListener("click", function () {
    toggleElectionStatus();
  });

  adminContent.addEventListener("click", function (event) {
    const target = event.target.closest("[data-action]");
    if (!target) {
      return;
    }

    const action = target.dataset.action;

    if (action === "results-tab") {
      state.tab = target.dataset.tab;
      state.filterCourse = null;
      render();
      return;
    }

    if (action === "filter-course") {
      state.filterCourse = target.dataset.course || null;
      if (state.results) {
        renderResults();
      } else {
        renderManagement();
      }
      return;
    }

    if (action === "open-add-modal") {
      state.showAdd = true;
      state.addPositionId = Number(target.dataset.positionId);
      state.saving = false;
      renderModal();
      return;
    }

    if (action === "delete-candidate") {
      deleteCandidate(target.dataset.candidateId, target.dataset.candidateName);
      return;
    }

    if (action === "save-schedule") {
      saveSchedule();
      return;
    }

    if (action === "delete-schedule") {
      deleteSchedule(Number(target.dataset.scheduleId));
      return;
    }

    if (action === "edit-schedule") {
      loadScheduleIntoForm(target.dataset.type, target.dataset.scheduleId);
      return;
    }

    if (action === "open-schedule-form") {
      openScheduleForm(target.dataset.type);
      return;
    }

    if (action === "cancel-schedule-form") {
      closeScheduleForm();
      return;
    }

    if (action === "open-clear-modal") {
      openClearModal(target.dataset.type, target.dataset.courseCode, target.dataset.target);
      return;
    }

    if (action === "open-history-modal") {
      state.showHistoryModal = true;
      state.viewingAdminEmail = null;
      renderModal();
      return;
    }

    if (action === "log-tab") {
      state.logTab = target.dataset.tab || "course";
      renderSettings();
      return;
    }

    if (action === "view-election-result") {
      const scheduleId = Number(target.dataset.scheduleId);
      state.viewingResult = {
        electionCode: target.dataset.electionCode,
        courseAbbr: target.dataset.courseAbbr || null,
        scheduleId: scheduleId,
        loading: true,
        error: null,
        data: null
      };
      renderModal();
      fetchElectionResult(scheduleId);
      return;
    }
  });

  adminContent.addEventListener("change", function (event) {
    const target = event.target.closest("[data-action]");
    if (!target) return;
    const action = target.dataset.action;

    if (action === "schedule-type") {
      state.scheduleForm.electionType = target.value;
      if (target.value === "republic") {
        state.scheduleForm.courseCode = "";
      }
      renderSettings();
      return;
    }
    if (action === "schedule-course") {
      state.scheduleForm.courseCode = target.value;
      return;
    }
    if (action === "schedule-start") {
      state.scheduleForm.startDatetime = target.value;
      return;
    }
    if (action === "schedule-end") {
      state.scheduleForm.endDatetime = target.value;
      return;
    }
    if (action === "course-schedule-filter") {
      state.courseScheduleFilter = target.value || "all";
      renderSettings();
      return;
    }
  });

  adminModalRoot.addEventListener("click", function (event) {
    if (event.target.classList.contains("admin-modal-overlay")) {
      const overlayAction = event.target.dataset.action;
      if (overlayAction === "clear-overlay") {
        closeClearModal();
        return;
      }
      if (overlayAction === "history-overlay") {
        state.showHistoryModal = false;
        state.viewingAdminEmail = null;
        renderModal();
        return;
      }
      if (overlayAction === "result-overlay") {
        state.viewingResult = null;
        renderModal();
        return;
      }
      if (overlayAction === "confirm-create-overlay") {
        if (state.savingSchedule) return;
        state.confirmCreateSchedule = null;
        renderModal();
        return;
      }
      state.showAdd = false;
      state.addPositionId = null;
      state.saving = false;
      renderModal();
      return;
    }

    const target = event.target.closest("[data-action]");
    if (!target) {
      return;
    }

    const action = target.dataset.action;

    if (action === "close-clear-modal") {
      closeClearModal();
      return;
    }

    if (action === "close-history-modal") {
      state.showHistoryModal = false;
      state.viewingAdminEmail = null;
      renderModal();
      return;
    }

    if (action === "view-admin-deletions") {
      state.viewingAdminEmail = target.dataset.adminEmail || null;
      renderModal();
      return;
    }

    if (action === "back-to-all-history") {
      state.viewingAdminEmail = null;
      renderModal();
      return;
    }

    if (action === "close-result-modal") {
      state.viewingResult = null;
      renderModal();
      return;
    }

    if (action === "confirm-clear") {
      confirmClear();
      return;
    }

    if (action === "cancel-confirm-create") {
      if (state.savingSchedule) return;
      state.confirmCreateSchedule = null;
      renderModal();
      return;
    }

    if (action === "confirm-create-schedule") {
      performSaveSchedule();
      return;
    }

    if (action === "close-modal") {
      state.showAdd = false;
      state.addPositionId = null;
      state.saving = false;
      renderModal();
      return;
    }

    if (action === "save-candidate") {
      saveCandidate();
    }
  });

  window.addEventListener("beforeunload", function () {
    stopAutoRefresh();
  });

  render();
});