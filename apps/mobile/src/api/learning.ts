import type { LoginResponse } from '../types/api';
import type {
  CatalogHome,
  Category,
  CheckoutResult,
  CourseDetail,
  CourseSearchParams,
  CourseSearchResult,
  Darsxona,
  EnrollmentSummary,
  LearnState,
  LessonContent,
  LessonSubmitResult,
  LinkedCenter,
  PlacementQuestion,
  PlacementResult,
  UserLevel,
} from '../types/learning';
import { request, type ApiConfig } from './client';

export interface RegisterPayload {
  fullName: string;
  phone: string;
  password: string;
  role: 'LEARNER' | 'TEACHER';
  specialty?: string;
  about?: string;
  experienceYears?: number;
}

export type RegisterResponse = (LoginResponse & { pending: false }) | { pending: true; message: string };

/** Ta'lim ekotizimi API'si (katalog, kurslar, Darsxonam). Demo rejimda server yo'q — chaqirilmaydi. */
export const learningApi = {
  register(cfg: ApiConfig, payload: RegisterPayload, deviceName: string): Promise<RegisterResponse> {
    return request<RegisterResponse>(cfg, '/auth/register', {
      method: 'POST',
      body: JSON.stringify({ ...payload, deviceName }),
    });
  },

  home(cfg: ApiConfig): Promise<CatalogHome> {
    return request<CatalogHome>(cfg, '/catalog/home');
  },

  categories(cfg: ApiConfig): Promise<Category[]> {
    return request<{ items: Category[] }>(cfg, '/catalog/categories').then((r) => r.items);
  },

  search(cfg: ApiConfig, p: CourseSearchParams): Promise<CourseSearchResult> {
    const qs = new URLSearchParams();
    if (p.q?.trim()) qs.set('q', p.q.trim());
    if (p.categoryId) qs.set('categoryId', String(p.categoryId));
    if (p.price) qs.set('price', p.price);
    if (p.level) qs.set('level', p.level);
    if (p.centerId) qs.set('centerId', String(p.centerId));
    if (p.sort) qs.set('sort', p.sort);
    if (p.page) qs.set('page', String(p.page));
    const s = qs.toString();
    return request<CourseSearchResult>(cfg, `/catalog/courses${s ? `?${s}` : ''}`);
  },

  course(cfg: ApiConfig, id: number): Promise<CourseDetail> {
    return request<CourseDetail>(cfg, `/catalog/courses/${id}`);
  },

  enroll(cfg: ApiConfig, id: number): Promise<{ enrollment: EnrollmentSummary }> {
    return request(cfg, `/courses/${id}/enroll`, { method: 'POST' });
  },

  checkout(cfg: ApiConfig, id: number): Promise<CheckoutResult> {
    return request(cfg, `/courses/${id}/checkout`, { method: 'POST', body: JSON.stringify({ provider: 'DEMO' }) });
  },

  confirmDemoOrder(cfg: ApiConfig, orderId: number): Promise<{ enrollment: EnrollmentSummary }> {
    return request(cfg, `/course-orders/${orderId}/confirm-demo`, { method: 'POST' });
  },

  placement(cfg: ApiConfig, id: number): Promise<{ questions: PlacementQuestion[] }> {
    return request(cfg, `/courses/${id}/placement`);
  },

  submitPlacement(cfg: ApiConfig, id: number, answers: Record<number, number>): Promise<PlacementResult> {
    return request(cfg, `/courses/${id}/placement`, { method: 'POST', body: JSON.stringify({ answers }) });
  },

  setLevel(cfg: ApiConfig, id: number, level: UserLevel): Promise<{ enrollment: EnrollmentSummary }> {
    return request(cfg, `/courses/${id}/level`, { method: 'POST', body: JSON.stringify({ level }) });
  },

  learn(cfg: ApiConfig, id: number): Promise<LearnState> {
    return request(cfg, `/courses/${id}/learn`);
  },

  lesson(cfg: ApiConfig, id: number): Promise<LessonContent> {
    return request(cfg, `/course-lessons/${id}`);
  },

  submitLesson(cfg: ApiConfig, id: number, answers: Record<number, number | string>): Promise<LessonSubmitResult> {
    return request(cfg, `/course-lessons/${id}/submit`, { method: 'POST', body: JSON.stringify({ answers }) });
  },

  darsxona(cfg: ApiConfig): Promise<Darsxona> {
    return request(cfg, '/darsxona');
  },

  linkCenter(cfg: ApiConfig, phone: string, password: string): Promise<{ centers: LinkedCenter[] }> {
    return request(cfg, '/darsxona/links', { method: 'POST', body: JSON.stringify({ phone, password }) });
  },

  unlinkCenter(cfg: ApiConfig, userId: number): Promise<{ ok: boolean }> {
    return request(cfg, `/darsxona/links/${userId}`, { method: 'DELETE' });
  },

  centerToken(cfg: ApiConfig, userId: number, deviceName: string): Promise<LoginResponse> {
    return request(cfg, `/darsxona/links/${userId}/token`, { method: 'POST', body: JSON.stringify({ deviceName }) });
  },
};
