const ABSTAIN = "__ABSTAIN__";

document.addEventListener("DOMContentLoaded", function () {
  const state = {
    tab: "course",
    my: {
      course: { ...(APP_DATA.votes.course || {}) },
      republic: { ...(APP_DATA.votes.republic || {}) }
    },
    done: {
      course: !!APP_DATA.elections.course.done,
      republic: !!APP_DATA.elections.republic.done
    },
    permits: {
      course: APP_DATA.elections.course.done
        ? {
            txHash: APP_DATA.elections.course.txHash,
            timestamp: APP_DATA.elections.course.timestamp,
            permitCode: APP_DATA.elections.course.permitCode
          }
        : null,
      republic: APP_DATA.elections.republic.done
        ? {
            txHash: APP_DATA.elections.republic.txHash,
            timestamp: APP_DATA.elections.republic.timestamp,
            permitCode: APP_DATA.elections.republic.permitCode
          }
        : null
    },
    confirm: null,
    confirmSubmit: false,
    showPermit: null,
    showLogout: false,
    submitting: false
  };

  const tabButtons = document.querySelectorAll(".v-tab-btn");
  const statusArea = document.getElementById("statusArea");
  const contentArea = document.getElementById("contentArea");
  const modalRoot = document.getElementById("modalRoot");

  function electionLabel(tab) {
    if (tab === "course") {
      const course = (APP_DATA.user && APP_DATA.user.course) ? APP_DATA.user.course : "";
      return course ? `Department Vote (${course})` : "Department Vote";
    }
    return "Student Republic";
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

  function getPositions(tab) {
    return APP_DATA.positions[tab] || [];
  }

  function getCandidates(tab, positionId) {
    const key = String(positionId);
    return (APP_DATA.candidates[tab] && APP_DATA.candidates[tab][key]) ? APP_DATA.candidates[tab][key] : [];
  }

  function getEligiblePositions(tab) {
    return getPositions(tab).filter(position => {
      return position.yearRestrict === null || Number(position.yearRestrict) === Number(APP_DATA.user.yearLevel);
    });
  }

  function getPositionsWithCandidates(tab) {
    return getEligiblePositions(tab).filter(position => getCandidates(tab, position.id).length > 0);
  }

  function getHiddenRestrictedCount(tab) {
    return getPositions(tab).filter(position => {
      return position.yearRestrict !== null && Number(position.yearRestrict) !== Number(APP_DATA.user.yearLevel);
    }).length;
  }

  function getDecidedCount(tab) {
    return Object.keys(state.my[tab] || {}).length;
  }

  function findCandidate(tab, positionId, candidateId) {
    const candidates = getCandidates(tab, positionId);
    return candidates.find(candidate => String(candidate.id) === String(candidateId)) || null;
  }

  function escapeHtml(value) {
    return String(value)
      .replaceAll("&", "&amp;")
      .replaceAll("<", "&lt;")
      .replaceAll(">", "&gt;")
      .replaceAll('"', "&quot;")
      .replaceAll("'", "&#039;");
  }

  function renderTabs() {
    tabButtons.forEach(button => {
      button.classList.toggle("active", button.dataset.tab === state.tab);
    });
  }

  function formatScheduleDate(value) {
    if (!value) return "—";
    const dt = new Date(value.replace(" ", "T"));
    if (isNaN(dt.getTime())) return value;
    return dt.toLocaleString("en-US", {
      month: "short", day: "numeric", year: "numeric",
      hour: "numeric", minute: "2-digit", hour12: true
    });
  }

  function getEffectiveStatus(tab) {
    const election = APP_DATA.elections[tab];
    const isOpen = !!election.isOpen;
    const schedule = election.schedule || { hasSchedule: false, state: "unscheduled" };
    const effectivelyOpen = isOpen && schedule.hasSchedule && schedule.state === "open";
    return { isOpen, schedule, effectivelyOpen };
  }

  function renderStatus() {
    const withCandidates = getPositionsWithCandidates(state.tab);
    const decided = getDecidedCount(state.tab);
    const hiddenCount = getHiddenRestrictedCount(state.tab);
    const total = withCandidates.length;
    const status = getEffectiveStatus(state.tab);
    const progress = total > 0 ? (decided / total) * 100 : 0;

    let chipText = "○ Voting Closed";
    let chipClass = "closed";
    if (status.effectivelyOpen) {
      chipText = "● Voting is Open";
      chipClass = "open";
    } else if (status.schedule.state === "pending") {
      chipText = "⏳ Voting Not Started";
    } else if (status.schedule.state === "ended") {
      chipText = "○ Voting Ended";
    } else if (!status.schedule.hasSchedule) {
      chipText = "○ Not Scheduled";
    }

    let html = `
      <section class="v-status">
        <div class="v-status-top">
          <div class="v-status-left">
            <span class="v-chip ${chipClass}">${chipText}</span>
            <span class="v-progress-label">${decided} / ${total} positions decided</span>
          </div>
        </div>
        <div class="v-progress-bar">
          <div class="v-progress-fill" style="width:${progress}%"></div>
        </div>
    `;

    if (status.schedule.hasSchedule) {
      html += `
        <div class="v-sched-note">
          <span>🗓</span>
          <span>
            Voting window: <strong>${escapeHtml(formatScheduleDate(status.schedule.startDatetime))}</strong>
            → <strong>${escapeHtml(formatScheduleDate(status.schedule.endDatetime))}</strong>
          </span>
        </div>
      `;
    }

    if (hiddenCount > 0) {
      html += `
        <div class="v-restrict-note">
          <span>ⓘ</span>
          <span>${hiddenCount} year-restricted position${hiddenCount > 1 ? "s" : ""} not applicable to ${escapeHtml(APP_DATA.user.yearLabel)} students ${hiddenCount > 1 ? "are" : "is"} hidden from your ballot.</span>
        </div>
      `;
    }

    html += `</section>`;
    statusArea.innerHTML = html;
  }

  function renderVotingCards() {
    const positions = getPositionsWithCandidates(state.tab);

    if (positions.length === 0) {
      return `
        <div class="v-center">
          <div class="v-center-icon">!</div>
          <h2 class="v-center-title">No Candidates Available</h2>
          <p class="v-center-text">There are currently no available candidates for the ${escapeHtml(electionLabel(state.tab))} ballot.</p>
        </div>
      `;
    }

    let html = `<div class="v-grid">`;

    positions.forEach(position => {
      const selectedValue = state.my[state.tab][String(position.id)];
      const abstained = selectedValue === ABSTAIN;
      const hasVoted = !!selectedValue && selectedValue !== ABSTAIN;
      const candidates = getCandidates(state.tab, position.id);

      html += `
        <div class="v-card">
          <div class="v-card-head">
            <div class="v-card-head-left">
              <h3 class="v-card-title">${escapeHtml(position.title)}</h3>
              <p class="v-card-desc">${escapeHtml(position.description || "")}</p>
              ${position.yearRestrict !== null ? `<div class="v-year-tag">${escapeHtml(yearShort(position.yearRestrict))} Only</div>` : ""}
            </div>
            ${hasVoted ? `<div class="voted-chip">✓ Voted</div>` : ""}
            ${abstained ? `<div class="abstained-chip">⊘ Abstained</div>` : ""}
          </div>
          <div class="v-card-body">
      `;

      if (abstained) {
        html += `
          <div class="v-abstained-msg">
            <div class="v-abstained-icon">⊘</div>
            <div>
              <div style="font-weight:700; color:#6b6560; font-size:14px;">You abstained from this position</div>
              <div style="font-size:12px; color:#a09a94; margin-top:2px;">Your decision has been recorded.</div>
            </div>
          </div>
        `;
      } else {
        candidates.forEach(candidate => {
          const selected = String(selectedValue) === String(candidate.id);
          const dimmed = hasVoted && !selected;

          html += `
            <div class="v-candidate-row ${selected ? "selected" : ""} ${dimmed ? "dimmed" : ""}">
              <div class="v-avatar ${selected ? "selected" : ""}">${escapeHtml(getInitials(candidate.name))}</div>
              <div class="v-candidate-info">
                <div class="v-candidate-name">${escapeHtml(candidate.name)}</div>
                <div class="v-candidate-meta">
                  ${escapeHtml(candidate.course)}
                  ${candidate.partylist ? ` · ${escapeHtml(candidate.partylist)}` : ""}
                  ${candidate.motto ? ` <em>— "${escapeHtml(candidate.motto)}"</em>` : ""}
                </div>
              </div>
              ${
                !selectedValue
                  ? `<button class="v-vote-btn" data-action="vote" data-position="${position.id}" data-candidate="${candidate.id}" data-candidate-name="${escapeHtml(candidate.name)}" data-position-title="${escapeHtml(position.title)}">Vote</button>`
                  : selected
                    ? `<div class="v-checkmark">✓</div>`
                    : ``
              }
            </div>
          `;
        });

        if (!selectedValue) {
          html += `
            <button class="v-abstain-btn" data-action="abstain" data-position="${position.id}" data-position-title="${escapeHtml(position.title)}">
              Abstain from this position
            </button>
          `;
        }
      }

      html += `
          </div>
        </div>
      `;
    });

    html += `</div>`;

    const decided = getDecidedCount(state.tab);
    const total = positions.length;
    const allDecided = total > 0 && decided >= total;

    if (decided > 0) {
      html += `
        <div class="v-submit-area">
          <button class="v-submit-btn" data-action="submit-ballot" ${state.submitting ? "disabled" : ""}>
            ${state.submitting ? "Submitting Ballot..." : `Submit ${escapeHtml(electionLabel(state.tab))} Ballot`}
          </button>
          <p class="v-submit-hint">
            ${
              allDecided
                ? "All positions decided — ready to submit your ballot."
                : `${total - decided} position(s) remaining. You can vote or abstain before submitting.`
            }
          </p>
        </div>
      `;
    }

    return html;
  }

  function renderContent() {
    const status = getEffectiveStatus(state.tab);

    if (state.done[state.tab]) {
      contentArea.innerHTML = `
        <div class="v-center">
          <div class="v-center-icon success">✓</div>
          <h2 class="v-center-title success">Ballot Submitted!</h2>
          <p class="v-center-text">Your votes for the ${escapeHtml(electionLabel(state.tab))} have been recorded. Thank you for participating in the democratic process.</p>
          <button class="v-permit-open-btn" data-action="open-permit" data-tab="${state.tab}">View Voting Permit</button>
        </div>
      `;
      return;
    }

    if (!status.schedule.hasSchedule) {
      contentArea.innerHTML = `
        <div class="v-center">
          <div class="v-center-icon">🗓</div>
          <h2 class="v-center-title">No Schedule Set</h2>
          <p class="v-center-text">The administrator has not yet scheduled the ${escapeHtml(electionLabel(state.tab))} for your group. Please check back later.</p>
        </div>
      `;
      return;
    }

    if (status.schedule.state === "pending") {
      contentArea.innerHTML = `
        <div class="v-center">
          <div class="v-center-icon">⏳</div>
          <h2 class="v-center-title">Voting Hasn't Started Yet</h2>
          <p class="v-center-text">The ${escapeHtml(electionLabel(state.tab))} opens on <strong>${escapeHtml(formatScheduleDate(status.schedule.startDatetime))}</strong>.</p>
        </div>
      `;
      return;
    }

    if (status.schedule.state === "ended") {
      contentArea.innerHTML = `
        <div class="v-center">
          <div class="v-center-icon">⏱</div>
          <h2 class="v-center-title">Voting Has Ended</h2>
          <p class="v-center-text">The ${escapeHtml(electionLabel(state.tab))} closed on <strong>${escapeHtml(formatScheduleDate(status.schedule.endDatetime))}</strong>.</p>
        </div>
      `;
      return;
    }

    if (!status.isOpen) {
      contentArea.innerHTML = `
        <div class="v-center">
          <div class="v-center-icon">🔒</div>
          <h2 class="v-center-title">Voting is Currently Closed</h2>
          <p class="v-center-text">The administrator has paused voting for the ${escapeHtml(electionLabel(state.tab))}. Please check back later.</p>
        </div>
      `;
      return;
    }

    contentArea.innerHTML = renderVotingCards();
  }

  function buildPermitSummary(tab) {
    const positions = getPositionsWithCandidates(tab);

    return positions.map(position => {
      const choice = state.my[tab][String(position.id)];

      if (choice === ABSTAIN) {
        return {
          position: position.title,
          choice: "Abstained",
          type: "abstained"
        };
      }

      if (!choice) {
        return {
          position: position.title,
          choice: "—",
          type: "empty"
        };
      }

      const candidate = findCandidate(tab, position.id, choice);

      return {
        position: position.title,
        choice: candidate ? candidate.name : "—",
        type: candidate ? "chosen" : "empty"
      };
    });
  }

  function renderConfirmModal() {
    if (!state.confirm) {
      return "";
    }

    const isAbstain = state.confirm.type === "abstain";

    return `
      <div class="v-modal-overlay" data-action="close-modal">
        <div class="v-modal">
          <div class="v-modal-handle"></div>
          <div class="v-modal-content">
            <h3 class="v-modal-title">${isAbstain ? "Confirm Abstain" : "Confirm Your Vote"}</h3>
            <div class="v-confirm-box" style="${isAbstain ? "background:#f5f3f0;border-color:#e5e0db;" : ""}">
              <div class="v-confirm-label">Position</div>
              <div class="v-confirm-value">${escapeHtml(state.confirm.positionTitle)}</div>
              ${
                isAbstain
                  ? `
                    <div class="v-confirm-label" style="margin-top:12px;">Action</div>
                    <div class="v-confirm-value" style="color:#6b6560;font-style:italic;">Abstain (No Vote)</div>
                  `
                  : `
                    <div class="v-confirm-label" style="margin-top:12px;">Candidate</div>
                    <div class="v-confirm-value">${escapeHtml(state.confirm.candidateName)}</div>
                  `
              }
            </div>
            <p class="v-confirm-note">
              ${
                isAbstain
                  ? "You are choosing not to vote for any candidate in this position. This action cannot be undone."
                  : "This action cannot be undone. Please make sure this is your final choice."
              }
            </p>
            <div class="v-modal-actions">
              <button class="v-btn-ghost" data-action="cancel-confirm">Cancel</button>
              <button class="v-btn-primary ${isAbstain ? "gray" : ""}" data-action="confirm-choice">
                ${isAbstain ? "Confirm Abstain" : "Confirm Vote"}
              </button>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  function renderSubmitConfirmModal() {
    if (!state.confirmSubmit) return "";

    const choices = state.my[state.tab] || {};
    const decidedKeys = Object.keys(choices);
    const decidedCount = decidedKeys.length;
    const abstainCount = decidedKeys.filter(k => choices[k] === ABSTAIN).length;
    const votedCount = decidedCount - abstainCount;

    return `
      <div class="v-modal-overlay" data-action="close-submit-confirm">
        <div class="v-modal">
          <div class="v-modal-handle"></div>
          <div class="v-modal-content">
            <h3 class="v-modal-title">Submit Ballot?</h3>
            <p class="v-confirm-note" style="margin-top:6px;">
              You are about to submit your ballot for the <strong>${escapeHtml(electionLabel(state.tab))}</strong>. Once submitted, your choices cannot be changed.
            </p>

            <div class="v-confirm-box" style="margin-top:14px;">
              <div class="v-confirm-label">Summary</div>
              <div class="v-confirm-value" style="display:flex;gap:18px;flex-wrap:wrap;">
                <span><strong>${votedCount}</strong> voted</span>
                <span style="color:#6b6560;"><strong>${abstainCount}</strong> abstained</span>
              </div>
            </div>

            <div class="v-modal-actions">
              <button class="v-btn-ghost" data-action="cancel-submit">Cancel</button>
              <button class="v-btn-primary" data-action="confirm-submit" ${state.submitting ? "disabled" : ""}>
                ${state.submitting ? "Submitting..." : "Confirm & Submit"}
              </button>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  function renderPermitModal() {
    if (!state.showPermit || !state.permits[state.showPermit]) {
      return "";
    }

    const tab = state.showPermit;
    const permit = state.permits[tab];
    const summary = buildPermitSummary(tab);
    const votedCount = summary.filter(item => item.type === "chosen").length;
    const abstainCount = summary.filter(item => item.type === "abstained").length;

    let rows = "";

    summary.forEach(item => {
      rows += `
        <div class="permit-table-row">
          <div class="permit-col" style="font-weight:600;color:#1a1410;">${escapeHtml(item.position)}</div>
          <div class="permit-col permit-vote ${item.type === "abstained" ? "abstained" : item.type === "chosen" ? "chosen" : ""}">
            ${escapeHtml(item.choice)}
          </div>
        </div>
      `;
    });

    return `
      <div class="v-modal-overlay" data-action="close-permit">
        <div class="v-modal permit-modal">
          <div class="permit-head">
            <div class="permit-badge">
              <img src="../images/logo.png" alt="SAC Logo">
            </div>
            <h2 class="permit-school">Saint Anthony's College</h2>
            <p class="permit-label">OFFICIAL VOTING PERMIT</p>
            <div class="permit-divider">
              <div class="permit-divider-line"></div>
              <div>★</div>
              <div class="permit-divider-line"></div>
            </div>
          </div>

          <div class="permit-body">
            <div class="permit-section">
              <div class="permit-section-title">VOTER INFORMATION</div>
              <div class="permit-info-grid">
                <div>
                  <div class="permit-info-label">Full Name</div>
                  <div class="permit-info-value">${escapeHtml(APP_DATA.user.name)}</div>
                </div>
                <div>
                  <div class="permit-info-label">Student ID</div>
                  <div class="permit-info-value">${escapeHtml(APP_DATA.user.studentId)}</div>
                </div>
                <div>
                  <div class="permit-info-label">Course & Year</div>
                  <div class="permit-info-value">${escapeHtml(APP_DATA.user.course)} — ${escapeHtml(APP_DATA.user.yearLabel)}</div>
                </div>
                <div>
                  <div class="permit-info-label">Election Type</div>
                  <div class="permit-info-value">${escapeHtml(electionLabel(tab))}</div>
                </div>
              </div>
            </div>

            <div class="permit-section">
              <div class="permit-section-title">VERIFICATION</div>
              <div class="permit-verify-grid">
                <div>
                  <div class="permit-info-label">Transaction Hash</div>
                  <div class="permit-info-value mono">${escapeHtml(permit.txHash || "")}</div>
                </div>
                <div>
                  <div class="permit-info-label">Timestamp</div>
                  <div class="permit-info-value">${escapeHtml(permit.timestamp || "")}</div>
                </div>
                <div>
                  <div class="permit-info-label">Permit Code</div>
                  <div class="permit-info-value">${escapeHtml(permit.permitCode || "—")}</div>
                </div>
                <div>
                  <div class="permit-info-label">Status</div>
                  <div class="permit-info-value verified">✓ VERIFIED & RECORDED</div>
                </div>
              </div>
            </div>

            <div class="permit-seal">
              <p class="permit-seal-text">
                This document certifies that the above-named student has successfully cast their ballot for the ${escapeHtml(electionLabel(tab))} Election.
              </p>
            </div>

            <div class="permit-action-row">
              <button class="permit-close-btn" data-action="close-permit">Close</button>
              <button class="permit-print-btn" data-action="print-permit">🖨 Print Permit</button>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  function renderLogoutModal() {
    if (!state.showLogout) {
      return "";
    }

    return `
      <div class="v-modal-overlay" data-action="close-logout">
        <div class="v-modal" style="max-width:380px;">
          <div class="v-modal-handle"></div>
          <div class="v-modal-content">
            <h3 class="v-modal-title">Log Out</h3>
            <p style="font-size:14px; color:#6b6560; margin-top:10px; line-height:1.6;">
              Are you sure you want to log out? Any unsaved ballot progress will be lost.
            </p>
            <div class="v-modal-actions" style="margin-top:24px;">
              <button class="v-btn-ghost" data-action="close-logout">Cancel</button>
              <a href="logout.php" class="v-btn-primary" style="text-decoration:none; display:inline-flex; align-items:center; justify-content:center;">
                Yes, Log Out
              </a>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  function renderModal() {
    modalRoot.innerHTML = renderConfirmModal() + renderSubmitConfirmModal() + renderPermitModal() + renderLogoutModal();
  }

  function render() {
    renderTabs();
    renderStatus();
    renderContent();
    renderModal();
  }

  function confirmChoice() {
    if (!state.confirm) {
      return;
    }

    const positionId = String(state.confirm.positionId);

    if (state.confirm.type === "abstain") {
      state.my[state.tab][positionId] = ABSTAIN;
    } else {
      state.my[state.tab][positionId] = Number(state.confirm.candidateId);
    }

    state.confirm = null;
    render();
  }

  async function submitBallot() {
    if (state.submitting) {
      return;
    }

    const choices = state.my[state.tab] || {};
    const decided = Object.keys(choices).length;

    if (decided === 0) {
      alert("Please vote for or abstain from at least one position before submitting.");
      return;
    }

    state.submitting = true;
    render();

    try {
      const response = await fetch("submit_ballot.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json"
        },
        body: JSON.stringify({
          election_type: state.tab,
          choices: choices
        })
      });

      const data = await response.json();

      if (!data.success) {
        alert(data.message || "Unable to submit ballot.");
        state.submitting = false;
        state.confirmSubmit = false;
        render();
        return;
      }

      state.done[state.tab] = true;
      state.permits[state.tab] = {
        txHash: data.txHash,
        timestamp: data.timestamp,
        permitCode: data.permitCode
      };
      state.showPermit = state.tab;
      state.submitting = false;
      state.confirmSubmit = false;
      render();
    } catch (error) {
      alert("Unable to submit ballot right now. Please try again.");
      state.submitting = false;
      state.confirmSubmit = false;
      render();
    }
  }

  tabButtons.forEach(button => {
    button.addEventListener("click", function () {
      state.tab = this.dataset.tab;
      render();
    });
  });

  const logoutBtn = document.querySelector(".v-logout-btn");
  if (logoutBtn) {
    logoutBtn.addEventListener("click", function (event) {
      event.preventDefault();
      state.showLogout = true;
      renderModal();
    });
  }

  contentArea.addEventListener("click", function (event) {
    const target = event.target.closest("[data-action]");
    if (!target) {
      return;
    }

    const action = target.dataset.action;

    if (action === "vote") {
      state.confirm = {
        type: "vote",
        positionId: target.dataset.position,
        candidateId: target.dataset.candidate,
        candidateName: target.dataset.candidateName,
        positionTitle: target.dataset.positionTitle
      };
      renderModal();
      return;
    }

    if (action === "abstain") {
      state.confirm = {
        type: "abstain",
        positionId: target.dataset.position,
        positionTitle: target.dataset.positionTitle
      };
      renderModal();
      return;
    }

    if (action === "submit-ballot") {
      const choices = state.my[state.tab] || {};
      if (Object.keys(choices).length === 0) {
        alert("Please vote for or abstain from at least one position before submitting.");
        return;
      }
      state.confirmSubmit = true;
      renderModal();
      return;
    }

    if (action === "open-permit") {
      state.showPermit = target.dataset.tab;
      renderModal();
    }
  });

  modalRoot.addEventListener("click", function (event) {
    if (event.target.classList.contains("v-modal-overlay")) {
      const action = event.target.dataset.action;
      if (action === "close-modal") {
        state.confirm = null;
        renderModal();
      } else if (action === "close-submit-confirm") {
        if (state.submitting) return;
        state.confirmSubmit = false;
        renderModal();
      } else if (action === "close-permit") {
        state.showPermit = null;
        renderModal();
      } else if (action === "close-logout") {
        state.showLogout = false;
        renderModal();
      }
      return;
    }

    const target = event.target.closest("[data-action]");
    if (!target) {
      return;
    }

    const action = target.dataset.action;

    if (action === "close-modal" || action === "cancel-confirm") {
      state.confirm = null;
      renderModal();
      return;
    }

    if (action === "close-logout") {
      state.showLogout = false;
      renderModal();
      return;
    }

    if (action === "confirm-choice") {
      confirmChoice();
      return;
    }

    if (action === "confirm-submit") {
      submitBallot();
      return;
    }

    if (action === "cancel-submit" || action === "close-submit-confirm") {
      if (state.submitting) return;
      state.confirmSubmit = false;
      renderModal();
      return;
    }

    if (action === "close-permit") {
      state.showPermit = null;
      renderModal();
      return;
    }

    if (action === "print-permit") {
      window.print();
    }
  });

  render();
});