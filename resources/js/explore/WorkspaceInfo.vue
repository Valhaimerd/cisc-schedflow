<script setup lang="ts">
import { shallowRef, useTemplateRef } from "vue";
import WorkspaceNavIcon from "./WorkspaceNavIcon.vue";
import { scheduleRequest } from "./schedule-workspace-api";

const props = defineProps<{ live?: boolean; registrar?: boolean; csrf: string }>();
const emit = defineEmits<{ session: [registrar: boolean, csrf: string] }>();
const dialog = useTemplateRef<HTMLDialogElement>("dialog");
const password = shallowRef("");
const error = shallowRef("");
const busy = shallowRef(false);

function openLogin() {
  error.value = "";
  dialog.value?.showModal();
}

async function changeSession() {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  try {
    const session = await scheduleRequest<{ registrar: boolean; csrfToken: string }>("session", {
      method: props.registrar ? "DELETE" : "POST", csrf: props.csrf,
      body: props.registrar ? undefined : { email: "registrar1@cisc.schedflow", password: password.value },
    });
    emit("session", session.registrar, session.csrfToken);
    dialog.value?.close();
  } catch (reason) {
    error.value = reason instanceof Error ? reason.message : "Unable to change the session.";
  } finally {
    password.value = "";
    busy.value = false;
  }
}

defineExpose({ openLogin });
</script>

<template>
  <div class="workspace-info">
    <div class="mode-buttons account-card" role="group" aria-label="Account">
      <button type="button" aria-haspopup="dialog" @click="openLogin">
        <WorkspaceNavIcon name="account" />
        {{ registrar ? "Registrar" : "Log in" }}
      </button>
    </div>
    <a class="overlay-toggle about-schedflow" href="/welcome">
      <WorkspaceNavIcon name="info" />
      About SchedFlow
    </a>

    <dialog ref="dialog" class="workspace-info-dialog" aria-labelledby="workspace-info-title" aria-describedby="workspace-info-copy" @keydown.esc.stop>
      <h2 id="workspace-info-title">{{ registrar ? "Registrar account" : "Log in" }}</h2>
      <p id="workspace-info-copy">{{ live ? "registrar1@cisc.schedflow" : "Sign-in is unavailable in this preview. You can browse the map and schedules as a guest." }}</p>
      <form v-if="live" class="registrar-form" @submit.prevent="changeSession">
        <label v-if="!registrar">Password <input v-model="password" type="password" autocomplete="current-password" required /></label>
        <p v-if="error" role="alert">{{ error }}</p>
        <div class="registrar-actions">
          <button type="button" class="overlay-toggle" :disabled="busy" @click="dialog?.close()">Close</button>
          <button type="submit" class="overlay-toggle" :disabled="busy">{{ registrar ? "Log out" : "Log in" }}</button>
        </div>
      </form>
      <form v-else method="dialog">
        <button type="submit" class="overlay-toggle" autofocus>
          <WorkspaceNavIcon name="close" />
          Close
        </button>
      </form>
    </dialog>
  </div>
</template>

<style scoped>
.account-card button {
  padding-inline: 10px;
  white-space: nowrap;
}

.account-card button:hover {
  background: #eef3e9;
}

.about-schedflow {
  text-decoration: none;
  white-space: nowrap;
}

.workspace-info-dialog {
  width: min(430px, calc(100% - 32px));
  padding: 18px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #fff;
  color: var(--ink);
  pointer-events: auto;
}

.workspace-info-dialog::backdrop {
  background: #0d241bb0;
  backdrop-filter: blur(5px);
}

.workspace-info-dialog h2 {
  margin: 0;
  font-size: 18px;
}

.workspace-info-dialog p {
  margin: 8px 0 16px;
}

.workspace-info-dialog form {
  display: flex;
  justify-content: flex-end;
}

.workspace-info-dialog .overlay-toggle {
  min-height: 44px;
}

.workspace-info-dialog .registrar-form { display: grid; gap: 12px; }
.registrar-form label { display: grid; gap: 4px; }
.registrar-form input { padding: 8px; border: 1px solid var(--line); border-radius: 6px; }
.registrar-actions { display: flex; justify-content: flex-end; gap: 8px; }

@media (max-width: 380px) {
  .account-card {
    padding-inline: 2px;
  }

  .account-card button {
    gap: 4px;
    padding-inline: 3px;
  }

  .about-schedflow {
    gap: 4px;
    padding-inline: 6px;
  }
}
</style>
