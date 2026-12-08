import type { Category } from "./types";

export function childrenOf(categories: Category[], parentId: number): Category[] {
  return categories.filter((c) => c.parent === parentId);
}

/** The selected category plus every category nested under it, at any depth —
 * used to filter products so picking a parent shows everything under it. */
export function descendantIds(categories: Category[], id: number): number[] {
  const ids = [id];
  for (const child of childrenOf(categories, id)) {
    ids.push(...descendantIds(categories, child.id));
  }
  return ids;
}

/** A category can have zero products directly on it but still have some
 * further down its own subtree (a parent's products live on its leaf
 * children, not on the parent itself) — so "has anything to show" has to
 * sum counts across the whole subtree, not just look at the category's own
 * count. Used to hide empty branches from every category listing (header
 * nav, mobile drawer, /browse pills) rather than showing a dead end with
 * nothing in it. */
export function hasProducts(categories: Category[], id: number): boolean {
  return descendantIds(categories, id).some((descendantId) => {
    const category = categories.find((c) => c.id === descendantId);
    return (category?.count ?? 0) > 0;
  });
}

/** The chain from the selected category up to (and including) its top-level
 * root, e.g. [root, mid, selected] — lets each row know which of its own
 * items is the "active" one, however many levels deep the pick was. */
export function ancestorChain(categories: Category[], selectedId: number | null): Category[] {
  if (selectedId === null) return [];
  const byId = new Map(categories.map((c) => [c.id, c]));
  const chain: Category[] = [];
  let current = byId.get(selectedId);
  while (current) {
    chain.unshift(current);
    current = current.parent ? byId.get(current.parent) : undefined;
  }
  return chain;
}
