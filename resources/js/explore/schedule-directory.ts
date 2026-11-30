import { computed, inject, type ComputedRef, type InjectionKey } from "vue";
import { catalog, type CatalogItem } from "./card-builder-catalog";

export const facultyDirectory: InjectionKey<ComputedRef<CatalogItem[] | undefined>> = Symbol("scheduleFaculty");

export function useScheduleFaculty() {
  const shared = inject(facultyDirectory);
  return computed(() => shared?.value ?? catalog.faculty);
}
