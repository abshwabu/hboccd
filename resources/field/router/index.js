import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import LoginView from '../views/LoginView.vue';
import HomeView from '../views/HomeView.vue';
import QueueView from '../views/QueueView.vue';
import CaptureView from '../views/CaptureView.vue';
import GateLogView from '../views/GateLogView.vue';
import ReceivingCountView from '../views/ReceivingCountView.vue';
import PutawayView from '../views/PutawayView.vue';
import StockCountView from '../views/StockCountView.vue';
import QuarantineCaptureView from '../views/QuarantineCaptureView.vue';
import EmptiesSortView from '../views/EmptiesSortView.vue';
import GateOutView from '../views/GateOutView.vue';
import PickerView from '../views/PickerView.vue';
import CheckerView from '../views/CheckerView.vue';
import LoaderView from '../views/LoaderView.vue';
import VanTripView from '../views/VanTripView.vue';
import VanStorekeeperView from '../views/VanStorekeeperView.vue';
import MyPayslipsView from '../views/MyPayslipsView.vue';

const routes = [
    { path: '/login', name: 'login', component: LoginView, meta: { guestOnly: true } },
    { path: '/', name: 'home', component: HomeView, meta: { requiresAuth: true } },
    { path: '/queue', name: 'queue', component: QueueView, meta: { requiresAuth: true } },
    { path: '/gate', name: 'gate', component: GateLogView, meta: { requiresAuth: true } },
    { path: '/receiving', name: 'receiving', component: ReceivingCountView, meta: { requiresAuth: true } },
    { path: '/putaway', name: 'putaway', component: PutawayView, meta: { requiresAuth: true } },
    { path: '/count', name: 'count', component: StockCountView, meta: { requiresAuth: true } },
    { path: '/quarantine', name: 'quarantine', component: QuarantineCaptureView, meta: { requiresAuth: true } },
    { path: '/empties', name: 'empties', component: EmptiesSortView, meta: { requiresAuth: true } },
    { path: '/gate-out', name: 'gate-out', component: GateOutView, meta: { requiresAuth: true } },
    { path: '/pick', name: 'pick', component: PickerView, meta: { requiresAuth: true } },
    { path: '/verify', name: 'verify', component: CheckerView, meta: { requiresAuth: true } },
    { path: '/load', name: 'load', component: LoaderView, meta: { requiresAuth: true } },
    { path: '/van-trip', name: 'van-trip', component: VanTripView, meta: { requiresAuth: true } },
    { path: '/van-storekeeper', name: 'van-storekeeper', component: VanStorekeeperView, meta: { requiresAuth: true } },
    { path: '/my-payslips', name: 'my-payslips', component: MyPayslipsView, meta: { requiresAuth: true } },
    { path: '/capture', name: 'capture', component: CaptureView, meta: { requiresAuth: true } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
];

export const router = createRouter({
    history: createWebHistory('/field'),
    routes,
});

router.beforeEach((to) => {
    const auth = useAuthStore();

    if (to.meta.requiresAuth && !auth.isAuthenticated) {
        return { name: 'login' };
    }

    if (to.meta.guestOnly && auth.isAuthenticated) {
        return { name: 'home' };
    }

    return true;
});
