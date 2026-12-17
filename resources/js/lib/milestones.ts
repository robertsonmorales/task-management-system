/**
 * Cumulative targets that split a contract number evenly over a number of milestones,
 * e.g. 35 over 4 gives 9, 18, 27, 35. Mirrors MilestoneProgress::splitEvenly in PHP.
 */
export function splitEvenly(contract: number, parts: number): number[] {
    if (parts < 1 || contract < 1) {
        return [];
    }

    return Array.from({ length: parts }, (_, index) => Math.ceil((contract * (index + 1)) / parts));
}
