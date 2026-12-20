<template>
  <v-container fluid class="pa-4">
    <div class="d-flex align-center justify-space-between mb-6">
       <div>
          <h1 class="text-h4 font-weight-black text-white mb-1">Content Calendar</h1>
          <p class="text-subtitle-2 text-white opacity-40">Visualize and manage your posting schedule.</p>
       </div>
       <div class="d-flex gap-2">
          <v-btn
            color="white"
            variant="outlined"
            prepend-icon="mdi-refresh"
            class="font-weight-bold"
            @click="refreshCalendar"
          >
            Refresh
          </v-btn>
          <v-btn
            color="primary"
            variant="flat"
            prepend-icon="mdi-plus"
            class="font-weight-bold d-none d-sm-flex"
            to="/posts/create"
          >
            Create Post
          </v-btn>
       </div>
    </div>

    <!-- Calendar Card -->
    <v-card class="rounded-xl overflow-hidden glass-card pa-4" :loading="loading">
        <FullCalendar ref="calendarRef" :options="calendarOptions" />
    </v-card>

    <!-- Post Details Modal -->
    <v-dialog v-model="detailsDialog" max-width="500">
      <v-card class="rounded-xl glass-card border-subtle">
        <v-card-title class="d-flex justify-space-between align-center pa-4 border-bottom border-opacity-10">
           <span class="text-h6 font-weight-bold text-white text-truncate">{{ selectedEvent?.title }}</span>
           <v-btn icon="mdi-close" variant="text" size="small" @click="detailsDialog = false"></v-btn>
        </v-card-title>
        
        <v-card-text class="pa-4">
           <div class="d-flex align-center mb-4">
              <v-chip
                :color="getStatusColor(selectedEvent?.extendedProps?.status)"
                size="small"
                class="font-weight-bold text-uppercase mr-2"
              >
                 {{ selectedEvent?.extendedProps?.status }}
              </v-chip>
              <span class="text-caption text-grey">{{ formatTime(selectedEvent?.start) }}</span>
           </div>

           <div class="mb-4">
               <div class="text-caption font-weight-bold text-white text-uppercase mb-1">Platforms</div>
               <div class="d-flex gap-2">
                   <v-icon 
                      v-for="(icon, index) in selectedEvent?.extendedProps?.platformIcons" 
                      :key="index"
                      color="white"
                      size="20"
                   >
                     {{ icon }}
                   </v-icon>
               </div>
           </div>

           <div class="pa-3 rounded-lg bg-surface-darken-1 border-subtle">
              <p class="text-body-2 text-white">{{ selectedEvent?.extendedProps?.content_full }}</p>
           </div>
        </v-card-text>

        <v-card-actions class="pa-4 pt-0">
           <v-spacer></v-spacer>
           <v-btn 
              variant="text" 
              color="white" 
              class="opacity-60"
              @click="detailsDialog = false"
            >
              Close
            </v-btn>
           <v-btn 
              color="primary" 
              variant="flat" 
              rounded="pill"
              class="px-6 font-weight-bold"
              :to="`/posts/${selectedEvent?.id}/edit`"
            >
              Edit Post
            </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Reschedule Dialog -->
    <v-dialog v-model="rescheduleDialog.show" max-width="400">
      <v-card class="rounded-xl glass-card border-subtle">
        <v-card-title class="pa-4 text-h6 font-weight-bold text-white">
          Reschedule Post
        </v-card-title>
        <v-card-text class="pa-4 pt-0">
          <p class="text-body-2 text-grey mb-4">
             Select the new date and time for <strong>{{ rescheduleDialog.event?.title }}</strong>.
          </p>
          <v-text-field
            v-model="rescheduleDialog.date"
            type="datetime-local"
            label="New Schedule Time"
            variant="outlined"
            hide-details
            class="mb-2"
          ></v-text-field>
        </v-card-text>
        <v-card-actions class="pa-4">
           <v-spacer></v-spacer>
           <v-btn
             variant="text"
             color="white"
             @click="cancelReschedule"
           >
             Cancel
           </v-btn>
           <v-btn
             color="primary"
             variant="flat"
             rounded="pill"
             class="px-6"
             :loading="rescheduleDialog.loading"
             @click="confirmReschedule"
           >
             Confirm
           </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-snackbar
      v-model="snackbar.show"
      :color="snackbar.color"
      timeout="3000"
      location="bottom right"
    >
      {{ snackbar.text }}
    </v-snackbar>
  </v-container>
</template>

<script setup>
import { ref, onMounted, computed, watch } from 'vue'
import { useRouter } from 'vue-router'
import FullCalendar from '@fullcalendar/vue3'
import dayGridPlugin from '@fullcalendar/daygrid'
import timeGridPlugin from '@fullcalendar/timegrid'
import listPlugin from '@fullcalendar/list'
import interactionPlugin from '@fullcalendar/interaction'
import apiClient from '@/api'
import dayjs from 'dayjs'
import { useDisplay } from 'vuetify'

const { mobile } = useDisplay()
const router = useRouter()
const calendarRef = ref(null)
const loading = ref(false)
const detailsDialog = ref(false)
const selectedEvent = ref(null)

const rescheduleDialog = ref({
    show: false,
    event: null,
    date: '',
    loading: false,
    revertFn: null
})

const snackbar = ref({
  show: false,
  text: '',
  color: 'success'
})

const showMessage = (text, color = 'success') => {
  snackbar.value = { show: true, text, color }
}

const handleDateClick = (arg) => {
  router.push({ 
      name: 'create-post', 
      query: { scheduled_at: arg.dateStr } 
  })
}

const handleEventClick = (info) => {
  selectedEvent.value = {
      id: info.event.id,
      title: info.event.title,
      start: info.event.start,
      extendedProps: info.event.extendedProps
  }
  detailsDialog.value = true
}

const handleEventDrop = (info) => {
    const droppedDate = dayjs(info.event.start)
    
    // If dropped in Month view, it might be 00:00. 
    // Try to preserve original time if possible, or just default to current time of drop
    // info.oldEvent.start has original time.
    
    let newTime = droppedDate
    if (info.view.type === 'dayGridMonth') {
        const originalTime = dayjs(info.oldEvent.start)
        newTime = droppedDate
            .hour(originalTime.hour())
            .minute(originalTime.minute())
    }

    rescheduleDialog.value = {
        show: true,
        event: info.event,
        date: newTime.format('YYYY-MM-DDTHH:mm'),
        loading: false,
        revertFn: info.revert
    }
}

const cancelReschedule = () => {
    if (rescheduleDialog.value.revertFn) {
        rescheduleDialog.value.revertFn()
    }
    rescheduleDialog.value.show = false
}

const confirmReschedule = async () => {
    rescheduleDialog.value.loading = true
    try {
        await apiClient.post('/posts/reschedule', {
            id: rescheduleDialog.value.event.id,
            start: dayjs(rescheduleDialog.value.date).toISOString()
        })
        showMessage('Post rescheduled successfully')
        rescheduleDialog.value.show = false
        refreshCalendar()
    } catch (err) {
        console.error('Reschedule failed', err)
        showMessage('Failed to reschedule post', 'error')
        if (rescheduleDialog.value.revertFn) {
            rescheduleDialog.value.revertFn()
        }
    } finally {
        rescheduleDialog.value.loading = false
    }
}


// Responsive Calendar Options
const calendarOptions = computed(() => ({
  plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
  initialView: mobile.value ? 'listWeek' : 'dayGridMonth',
  headerToolbar: {
    left: mobile.value ? 'prev,next' : 'prev,next today',
    center: 'title',
    right: mobile.value ? 'listWeek,dayGridMonth' : 'dayGridMonth,timeGridWeek,listWeek'
  },
  editable: true,
  selectable: true,
  selectMirror: true,
  dayMaxEvents: true,
  weekends: true,
  events: async (fetchInfo, successCallback, failureCallback) => {
      try {
          const response = await apiClient.get('/calendar/events', {
              params: {
                  start: fetchInfo.startStr,
                  end: fetchInfo.endStr
              }
          })
          successCallback(response.data)
      } catch (err) {
          console.error('Fetch events failed', err)
          failureCallback(err)
      }
  },
  eventClick: handleEventClick,
  eventDrop: handleEventDrop,
  dateClick: handleDateClick,
  height: 'auto',
  themeSystem: 'standard'
}))

const refreshCalendar = () => {
    if (calendarRef.value) {
        calendarRef.value.getApi().refetchEvents()
    }
}

const getStatusColor = (status) => {
    switch (status) {
        case 'published': return 'success'
        case 'failed': return 'error'
        case 'processing': return 'info'
        case 'scheduled': return 'warning'
        default: return 'grey'
    }
}

const formatTime = (date) => {
    return dayjs(date).format('MMM D, YYYY h:mm A')
}
</script>

<style>
/* FullCalendar Customization for Dark Theme */
.fc {
    --fc-border-color: rgba(255, 255, 255, 0.1);
    --fc-page-bg-color: transparent;
    --fc-neutral-bg-color: rgba(255, 255, 255, 0.05);
    --fc-today-bg-color: rgba(var(--v-theme-primary), 0.1);
    --fc-list-event-hover-bg-color: rgba(255, 255, 255, 0.05);
    color: white;
    font-family: inherit;
}

.fc-theme-standard .fc-scrollgrid {
    border: 1px solid var(--fc-border-color);
    border-radius: 16px;
}

.fc-daygrid-day-number, .fc-col-header-cell-cushion {
    color: white;
    text-decoration: none;
}

.fc-button-primary {
    background-color: rgba(255, 255, 255, 0.1) !important;
    border: 1px solid rgba(255, 255, 255, 0.1) !important;
    color: white !important;
    text-transform: capitalize;
    font-weight: 700;
}

.fc-button-primary:hover {
    background-color: rgba(255, 255, 255, 0.2) !important;
}

.fc-button-active {
    background-color: rgb(var(--v-theme-primary)) !important;
    border-color: rgb(var(--v-theme-primary)) !important;
}

.fc-event {
    cursor: pointer;
    border: none;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.glass-card {
    background: rgba(255, 255, 255, 0.03);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.05);
}

.bg-surface-darken-1 {
    background: rgba(0, 0, 0, 0.2);
}

.border-subtle {
    border: 1px solid rgba(255, 255, 255, 0.1);
}

/* Mobile Optimizations */
@media (max-width: 600px) {
    .fc-button {
        padding: 8px 12px !important;
        font-size: 0.8rem !important;
        min-height: 44px !important; /* Touch target size */
    }
    
    .fc-toolbar-title {
        font-size: 1.1rem !important;
    }

    .fc-header-toolbar {
        flex-direction: column;
        gap: 12px;
    }
}
</style>
