<template>
  <div class="card pomodoro-card">
    <div class="card-header pomodoro-header">
      <div class="pomodoro-title-group">
        <div class="pomodoro-icon-badge">⏱️</div>
        <div>
          <h2 class="pomodoro-heading">Pomodoro Timer</h2>
          <p class="pomodoro-subheading">Fokus pada satu task dalam satu sesi.</p>
        </div>
      </div>

      <!-- Mode Selector Pills -->
      <div class="pomodoro-mode-group" role="group" aria-label="Mode Pomodoro">
        <button
          type="button"
          class="pomodoro-mode-btn"
          :class="{ 'is-active': mode === 'focus' }"
          @click="switchMode('focus')"
        >
          Fokus (25m)
        </button>
        <button
          type="button"
          class="pomodoro-mode-btn"
          :class="{ 'is-active': mode === 'shortBreak' }"
          @click="switchMode('shortBreak')"
        >
          Istirahat (5m)
        </button>
        <button
          type="button"
          class="pomodoro-mode-btn"
          :class="{ 'is-active': mode === 'longBreak' }"
          @click="switchMode('longBreak')"
        >
          Istirahat Panjang (15m)
        </button>
      </div>
    </div>

    <div class="card-body pomodoro-body">
      <!-- Digital Clock Readout -->
      <div class="pomodoro-display">
        <div class="pomodoro-time">{{ formattedTime }}</div>
        <div class="pomodoro-mode-label">{{ currentModeLabel }}</div>
      </div>

      <!-- Progress Bar Indicator -->
      <div class="pomodoro-progress-track" aria-hidden="true">
        <div
          class="pomodoro-progress-fill"
          :class="'is-' + mode"
          :style="{ width: progressPercent + '%' }"
        ></div>
      </div>

      <!-- Playback Controls -->
      <div class="pomodoro-controls">
        <button
          type="button"
          class="btn btn-primary pomodoro-btn-main"
          @click="togglePlay"
        >
          <span v-if="isRunning">⏸ Jeda</span>
          <span v-else>▶ Mulai</span>
        </button>

        <button
          type="button"
          class="btn btn-secondary"
          @click="resetTimer"
          title="Kembalikan durasi ke awal sesi"
        >
          ↺ Reset
        </button>

        <button
          type="button"
          class="btn btn-secondary"
          @click="skipSession"
          title="Lewati sesi saat ini ke mode berikutnya"
        >
          ⏭ Lewati
        </button>
      </div>

      <!-- Cycle Tracker & Session Stats -->
      <div class="pomodoro-cycle-row">
        <div class="pomodoro-cycle-meta">
          <span class="pomodoro-cycle-text">
            Siklus: <strong>{{ cycleProgress }}/4</strong>
          </span>
          <div class="pomodoro-dots" title="Progres 4 sesi fokus menuju istirahat panjang">
            <span
              v-for="i in 4"
              :key="i"
              class="pomodoro-dot"
              :class="{ 'is-filled': i <= cycleProgress }"
            ></span>
          </div>
        </div>

        <div class="pomodoro-total-badge">
          <span>Total fokus: <strong>{{ totalSessions }}</strong> sesi</span>
        </div>
      </div>

      <!-- Associated Task Link -->
      <div class="pomodoro-task-section">
        <div v-if="currentLinkedTask" class="pomodoro-linked-banner">
          <div class="pomodoro-linked-info">
            <span class="pomodoro-linked-tag">Task:</span>
            <span class="pomodoro-linked-title">#{{ currentLinkedTask.id }} {{ currentLinkedTask.title }}</span>
          </div>
          <button
            type="button"
            class="pomodoro-unlink-btn"
            @click="unlinkTask"
            title="Lepas tautan task dari sesi timer"
          >
            ✕ Lepas
          </button>
        </div>

        <div v-else class="pomodoro-select-wrapper">
          <label for="pomodoro-task-select" class="pomodoro-select-label">
            Pilih task (opsional):
          </label>
          <select
            id="pomodoro-task-select"
            v-model="selectedTaskId"
            class="form-select form-select-sm pomodoro-select"
            @change="persistState"
          >
            <option :value="null">-- Pilih task --</option>
            <option
              v-for="task in availableTasks"
              :key="task.id"
              :value="task.id"
            >
              #{{ task.id }} - {{ task.title }} {{ task.status === 'completed' ? '(Selesai)' : '' }}
            </option>
          </select>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';

const props = defineProps({
  tasks: {
    type: Array,
    default: () => [],
  },
});

const emit = defineEmits(['notify']);

// Durations in seconds
const DURATIONS = {
  focus: 25 * 60,      // 1500s (25m)
  shortBreak: 5 * 60,  // 300s (5m)
  longBreak: 15 * 60,  // 900s (15m)
};

const STORAGE_KEY = 'uts_task_tracker_pomodoro';

// Reactive State
const mode = ref('focus'); // 'focus' | 'shortBreak' | 'longBreak'
const remainingSeconds = ref(DURATIONS.focus);
const isRunning = ref(false);
const targetEndTime = ref(null);
const cycleProgress = ref(0); // 0, 1, 2, 3, 4
const totalSessions = ref(0); // Lifetime / session completed count
const selectedTaskId = ref(null);

let intervalId = null;

// Computed Properties
const formattedTime = computed(() => {
  const m = Math.floor(remainingSeconds.value / 60);
  const s = remainingSeconds.value % 60;
  return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
});

const currentModeLabel = computed(() => {
  switch (mode.value) {
    case 'focus':
      return 'Sesi Fokus Penuh';
    case 'shortBreak':
      return 'Istirahat Singkat';
    case 'longBreak':
      return 'Istirahat Panjang';
    default:
      return '';
  }
});

const progressPercent = computed(() => {
  const total = DURATIONS[mode.value] || DURATIONS.focus;
  const elapsed = total - remainingSeconds.value;
  return Math.min(100, Math.max(0, (elapsed / total) * 100));
});

const availableTasks = computed(() => {
  if (!Array.isArray(props.tasks)) return [];
  // Prioritize pending tasks, then completed tasks
  return [...props.tasks].sort((a, b) => {
    if (a.status === 'pending' && b.status === 'completed') return -1;
    if (a.status === 'completed' && b.status === 'pending') return 1;
    return b.id - a.id;
  });
});

const currentLinkedTask = computed(() => {
  if (!selectedTaskId.value || !Array.isArray(props.tasks)) return null;
  return props.tasks.find((t) => t.id === selectedTaskId.value) || null;
});

// Controls & Actions
function togglePlay() {
  if (isRunning.value) {
    pauseTimer();
  } else {
    startTimer();
  }
}

function startTimer() {
  if (remainingSeconds.value <= 0) {
    remainingSeconds.value = DURATIONS[mode.value];
  }
  isRunning.value = true;
  targetEndTime.value = Date.now() + remainingSeconds.value * 1000;
  persistState();
  startInterval();
  updateDocumentTitle();
}

function pauseTimer() {
  isRunning.value = false;
  if (targetEndTime.value) {
    const diff = Math.max(0, Math.ceil((targetEndTime.value - Date.now()) / 1000));
    remainingSeconds.value = diff;
  }
  targetEndTime.value = null;
  clearInterval(intervalId);
  intervalId = null;
  persistState();
  updateDocumentTitle();
}

function resetTimer() {
  pauseTimer();
  remainingSeconds.value = DURATIONS[mode.value];
  // Counters are never modified on reset
  persistState();
  updateDocumentTitle();
}

function switchMode(newMode) {
  if (mode.value === newMode && remainingSeconds.value === DURATIONS[newMode] && !isRunning.value) {
    return;
  }

  // Manually switching between modes must not modify cycleProgress or totalSessions
  pauseTimer();
  mode.value = newMode;
  remainingSeconds.value = DURATIONS[newMode];
  persistState();
  updateDocumentTitle();
}

function skipSession() {
  pauseTimer();
  // Skipping a session never increments counters
  if (mode.value === 'focus') {
    // Skipping a Focus session must ALWAYS lead to Short Break
    mode.value = 'shortBreak';
  } else if (mode.value === 'longBreak') {
    // Reset cycleProgress to 0 only when an earned Long Break is completed or skipped and returning to Focus
    if (cycleProgress.value >= 4) {
      cycleProgress.value = 0;
    }
    mode.value = 'focus';
  } else {
    // Short break skipped -> returns to focus
    mode.value = 'focus';
  }

  remainingSeconds.value = DURATIONS[mode.value];
  persistState();
  updateDocumentTitle();
  emit('notify', 'Sesi dilewati. Mode berikutnya siap dalam status jeda.');
}

function unlinkTask() {
  selectedTaskId.value = null;
  persistState();
}

// Timer Ticker Loop
function startInterval() {
  clearInterval(intervalId);
  intervalId = setInterval(() => {
    if (!isRunning.value || !targetEndTime.value) return;

    const diff = Math.ceil((targetEndTime.value - Date.now()) / 1000);

    if (diff <= 0) {
      remainingSeconds.value = 0;
      handleSessionCompleted();
    } else {
      remainingSeconds.value = diff;
      updateDocumentTitle();
    }
  }, 500);
}

// Natural Session Completion
function handleSessionCompleted() {
  // Always stop timer interval and clear target end time
  pauseTimer();
  playChime();

  if (mode.value === 'focus') {
    // Naturally completed focus session increments both counters
    totalSessions.value++;
    cycleProgress.value++;

    if (cycleProgress.value >= 4) {
      cycleProgress.value = 4; // Show 4/4 while Long Break is active
      mode.value = 'longBreak';
      remainingSeconds.value = DURATIONS.longBreak;
      emit('notify', '4 sesi fokus selesai. Waktunya istirahat panjang (15 menit). Tekan Mulai saat Anda siap.');
    } else {
      mode.value = 'shortBreak';
      remainingSeconds.value = DURATIONS.shortBreak;
      emit('notify', `Sesi fokus selesai (Siklus ${cycleProgress.value}/4). Waktunya istirahat singkat (5 menit). Tekan Mulai saat Anda siap.`);
    }
  } else if (mode.value === 'longBreak') {
    // Returning to focus after naturally completed earned long break resets cycle progress
    cycleProgress.value = 0;
    mode.value = 'focus';
    remainingSeconds.value = DURATIONS.focus;
    emit('notify', 'Waktu istirahat panjang selesai. Siklus baru siap. Tekan Mulai saat Anda siap.');
  } else {
    // Short break naturally completed
    mode.value = 'focus';
    remainingSeconds.value = DURATIONS.focus;
    emit('notify', 'Waktu istirahat singkat selesai. Siap kembali fokus? Tekan Mulai saat Anda siap.');
  }

  // The next session is strictly PAUSED at full duration
  persistState();
  updateDocumentTitle();
}

// Inactive Tab / Sleep Recovery Check
function handleVisibilityChange() {
  if (document.hidden) return;

  if (isRunning.value && targetEndTime.value) {
    const diff = Math.ceil((targetEndTime.value - Date.now()) / 1000);
    if (diff <= 0) {
      remainingSeconds.value = 0;
      handleSessionCompleted();
    } else {
      remainingSeconds.value = diff;
      updateDocumentTitle();
    }
  }
}

// Web Audio API Chime (3-Tone Gentle Chord)
function playChime() {
  try {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) return;
    const ctx = new AudioCtx();
    const notes = [523.25, 659.25, 783.99]; // C5, E5, G5
    let activeOscillators = notes.length;

    const closeAudioContext = () => {
      if (ctx && ctx.state !== 'closed') {
        ctx.close().catch(() => {});
      }
    };

    notes.forEach((freq, idx) => {
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      const startTime = ctx.currentTime + idx * 0.12;
      const stopTime = startTime + 0.65;

      osc.frequency.setValueAtTime(freq, startTime);
      gain.gain.setValueAtTime(0, startTime);
      gain.gain.linearRampToValueAtTime(0.18, startTime + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, startTime + 0.6);

      osc.connect(gain);
      gain.connect(ctx.destination);

      osc.onended = () => {
        activeOscillators--;
        if (activeOscillators <= 0) {
          closeAudioContext();
        }
      };

      osc.start(startTime);
      osc.stop(stopTime);
    });

    // Safety fallback to guarantee AudioContext closure if onended is delayed or skipped
    setTimeout(closeAudioContext, 1500);
  } catch {
    // Autoplay or audio context permission restricted - ignore gracefully
  }
}

// Browser Tab Title
function updateDocumentTitle() {
  if (isRunning.value) {
    document.title = `(${formattedTime.value}) ${mode.value === 'focus' ? 'Fokus' : 'Istirahat'} • Task Tracker`;
  } else {
    document.title = 'Task Tracker';
  }
}

// LocalStorage Persistence
function persistState() {
  try {
    const state = {
      mode: mode.value,
      remainingSeconds: remainingSeconds.value,
      isRunning: isRunning.value,
      targetEndTime: targetEndTime.value,
      cycleProgress: cycleProgress.value,
      totalSessions: totalSessions.value,
      selectedTaskId: selectedTaskId.value,
    };
    localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
  } catch {
    // Storage access unavailable
  }
}

function restoreState() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) return;
    const state = JSON.parse(raw);

    if (state.mode && DURATIONS[state.mode]) {
      mode.value = state.mode;
    }
    if (typeof state.cycleProgress === 'number') {
      cycleProgress.value = Math.min(4, Math.max(0, state.cycleProgress));
    }
    if (typeof state.totalSessions === 'number') {
      totalSessions.value = Math.max(0, state.totalSessions);
    }
    if (state.selectedTaskId) {
      selectedTaskId.value = state.selectedTaskId;
    }

    if (state.isRunning && state.targetEndTime) {
      const diff = Math.ceil((state.targetEndTime - Date.now()) / 1000);
      if (diff <= 0) {
        // Expired while tab/browser was closed: process exactly once, paused
        remainingSeconds.value = 0;
        handleSessionCompleted();
      } else {
        remainingSeconds.value = diff;
        isRunning.value = true;
        targetEndTime.value = state.targetEndTime;
        startInterval();
        updateDocumentTitle();
      }
    } else if (typeof state.remainingSeconds === 'number' && state.remainingSeconds > 0) {
      remainingSeconds.value = state.remainingSeconds;
      isRunning.value = false;
      targetEndTime.value = null;
    } else {
      remainingSeconds.value = DURATIONS[mode.value];
    }
  } catch {
    // Invalid JSON or storage failure
  }
}

// Lifecycle Hooks
onMounted(() => {
  restoreState();
  document.addEventListener('visibilitychange', handleVisibilityChange);
});

onUnmounted(() => {
  clearInterval(intervalId);
  intervalId = null;
  document.removeEventListener('visibilitychange', handleVisibilityChange);
  document.title = 'Task Tracker';
});

// Watch task list in case linked task was deleted
watch(
  () => props.tasks,
  (newTasks) => {
    if (selectedTaskId.value && Array.isArray(newTasks)) {
      const exists = newTasks.some((t) => t.id === selectedTaskId.value);
      if (!exists) {
        selectedTaskId.value = null;
        persistState();
      }
    }
  },
  { deep: true }
);
</script>

