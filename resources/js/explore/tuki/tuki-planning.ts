type Part = { cardId: string; part: number; label: string; section: string };
type OutstandingPart = Part & { reason: string };

export type PlanOption = {
  id: string;
  placed: number;
  alreadyPlaced: number;
  newlyPlaced: number;
  outstanding: OutstandingPart[];
  placements: string[];
  moveLabels?: { id: string; label: string; before: string; after: string }[];
};

export type PlanningResult = {
  section: string | null;
  requestedParts: Part[];
  fixed: (Part & { id: string; roomLabel: string; timeLabel?: string })[];
  unknownExternal: OutstandingPart[];
  options: PlanOption[];
  searchLimited: boolean;
  version?: { revision: number; awaitingDecision: boolean };
};
