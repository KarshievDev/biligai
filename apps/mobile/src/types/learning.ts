export type CourseLevel = 'ALL' | 'BEGINNER' | 'INTERMEDIATE' | 'ADVANCED';
export type UserLevel = 'BEGINNER' | 'INTERMEDIATE' | 'ADVANCED';

export interface Category {
  id: number;
  name: string;
  slug: string;
}

export interface CourseProvider {
  type: 'CENTER' | 'TEACHER';
  id: number;
  name: string;
}

export interface EnrollmentSummary {
  courseId: number;
  status: 'ACTIVE' | 'COMPLETED';
  level: UserLevel | null;
  levelLabel: string | null;
  placementScore: number | null;
  needsLevel: boolean;
  lessonsTotal: number;
  lessonsDone: number;
  progress: number;
}

export interface CourseCard {
  id: number;
  title: string;
  summary: string | null;
  category: { id: number; name: string } | null;
  level: CourseLevel;
  levelLabel: string;
  price: number;
  isFree: boolean;
  lessonsCount: number;
  studentsCount: number;
  provider: CourseProvider;
  enrollment?: EnrollmentSummary;
}

export interface CenterCard {
  id: number;
  name: string;
  address: string | null;
  coursesCount: number;
  minPrice: number;
}

export interface CatalogHome {
  categories: Category[];
  newest: CourseCard[];
  popular: CourseCard[];
  free: CourseCard[];
  centers: CenterCard[];
}

export interface CourseSearchResult {
  items: CourseCard[];
  page: number;
  limit: number;
  total: number;
}

export interface CourseSearchParams {
  q?: string;
  categoryId?: number | null;
  price?: 'free' | 'paid' | null;
  level?: UserLevel | null;
  centerId?: number | null;
  sort?: 'new' | 'popular' | 'price_asc' | 'price_desc';
  page?: number;
}

export interface CourseDetail extends Omit<CourseCard, 'enrollment'> {
  description: string | null;
  passPercent: number;
  hasPlacement: boolean;
  lessons: Array<{ id: number; title: string; level: CourseLevel; isPreview: boolean; tasks: number }>;
  enrollment: EnrollmentSummary | null;
}

export interface PlacementQuestion {
  id: number;
  question: string;
  options: string[];
}

export interface PlacementResult {
  level: UserLevel;
  levelLabel: string;
  percent: number;
  correct: number;
  total: number;
}

export interface LearnLesson {
  id: number;
  title: string;
  level: CourseLevel;
  state: 'DONE' | 'OPEN' | 'LOCKED';
  isPreview: boolean;
}

export interface LearnState {
  course: { id: number; title: string; passPercent: number };
  enrollment: EnrollmentSummary;
  hasPlacement: boolean;
  lessons: LearnLesson[];
}

export interface LessonTask {
  id: number;
  kind: 'QUIZ' | 'TEXT';
  prompt: string;
  options: string[] | null;
}

export interface LessonContent {
  id: number;
  courseId: number;
  title: string;
  level: CourseLevel;
  content: string | null;
  videoUrl: string | null;
  readOnly: boolean;
  completed: boolean;
  bestScore: number | null;
  passPercent: number;
  tasks: LessonTask[];
}

export interface LessonSubmitResult {
  score: number;
  passed: boolean;
  passPercent: number;
  results: Array<{ taskId: number; correct: boolean; correctIndex?: number; explanation?: string | null }>;
  nextLessonId: number | null;
  courseCompleted: boolean;
}

export interface LinkedCenter {
  id: number;
  centerId: number | null;
  centerName: string;
  role: string;
  roleLabel: string;
  fullName: string;
}

export interface Darsxona {
  courses: CourseCard[];
  centers: LinkedCenter[];
  canLink: boolean;
}

export interface CheckoutResult {
  orderId: number;
  amount: number;
  provider: string;
  demo: boolean;
}

export function formatPrice(price: number): string {
  if (price <= 0) return 'Bepul';
  return `${String(price).replace(/\B(?=(\d{3})+(?!\d))/g, ' ')} so'm`;
}
