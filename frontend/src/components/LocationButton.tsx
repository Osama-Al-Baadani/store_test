"use client";

import dynamic from "next/dynamic";
import { useEffect, useState } from "react";
import { MapPin } from "lucide-react";
import { useTranslations } from "next-intl";
import type { LocationPickResult } from "./LocationPickerModal";
import type { DeliveryZone } from "@/lib/types";

const LocationPickerModal = dynamic(() => import("./LocationPickerModal"), { ssr: false });

const STORAGE_KEY = "storeseco_location_v1";

export default function LocationButton({ deliveryZones }: { deliveryZones: DeliveryZone[] }) {
  const t = useTranslations("locationPicker");
  const [location, setLocation] = useState<LocationPickResult | null>(null);
  const [showPicker, setShowPicker] = useState(false);

  // Same hydration-safe pattern as CartProvider/AuthProvider — loaded in an
  // effect so the server-rendered (default city) markup always matches the
  // first client render.
  useEffect(() => {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      // eslint-disable-next-line react-hooks/set-state-in-effect
      if (raw) setLocation(JSON.parse(raw));
    } catch {
      // corrupted/blocked storage — falls back to the default city label
    }
  }, []);

  function confirm(result: LocationPickResult) {
    setLocation(result);
    setShowPicker(false);
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(result));
    } catch {
      // storage full/blocked — selection just won't persist across reloads
    }
  }

  return (
    <>
      <button
        type="button"
        onClick={() => setShowPicker(true)}
        className="hidden shrink-0 items-center gap-1.5 rounded-full px-3 py-2 text-sm font-medium text-navy-900 transition hover:bg-black/5 sm:flex"
      >
        <MapPin className="h-4 w-4 text-navy-900" aria-hidden />
        {location?.city || t("defaultCity")}
      </button>

      {showPicker && (
        <LocationPickerModal
          initialLat={location?.lat}
          initialLng={location?.lng}
          initialLocationType={location?.locationType}
          deliveryZones={deliveryZones}
          onConfirm={confirm}
          onClose={() => setShowPicker(false)}
        />
      )}
    </>
  );
}
