#!/usr/bin/env python3
"""Read-only live browser parity checks for Central Staging tour UI."""
from __future__ import annotations

import json
from pathlib import Path

from playwright.sync_api import sync_playwright

SINGLE_CARD_URL = (
    "https://tours.dev.mad4b.com/tours-and-activities/"
    "nile-cruise-luxor-to-aswan-5-days/"
)
MULTI_CARD_URL = (
    "https://tours.dev.mad4b.com/tours-and-activities/"
    "best-of-egypt-cairo-luxor-nile-cruise-red-sea-12-days/"
)
VIEWPORTS = ((390, 844, True), (1440, 900, False))
RESULT_PATH = Path("artifacts/central-tour-popup-carousel.json")


def active_index(page) -> int:
    return page.locator(".mad4b-extra-cards-carousel .swiper").evaluate(
        "el => el.swiper.activeIndex"
    )


def dispatch_touch_swipe(page, direction: str) -> None:
    """Dispatch a Chromium CDP touch gesture over the Extras Swiper wrapper."""
    wrapper = page.locator(".mad4b-extra-cards-carousel .swiper-wrapper")
    wrapper.scroll_into_view_if_needed()
    bounds = wrapper.bounding_box()
    if not bounds:
        raise AssertionError("Extras Swiper wrapper has no visible bounding box")

    y = bounds["y"] + bounds["height"] / 2
    left = bounds["x"] + bounds["width"] * 0.18
    right = bounds["x"] + bounds["width"] * 0.82
    start_x, end_x = (right, left) if direction == "next" else (left, right)
    cdp = page.context.new_cdp_session(page)
    try:
        cdp.send(
            "Input.dispatchTouchEvent",
            {"type": "touchStart", "touchPoints": [{"id": 1, "x": start_x, "y": y}]},
        )
        for fraction in (0.3, 0.65, 1.0):
            x = start_x + (end_x - start_x) * fraction
            cdp.send(
                "Input.dispatchTouchEvent",
                {"type": "touchMove", "touchPoints": [{"id": 1, "x": x, "y": y}]},
            )
        cdp.send("Input.dispatchTouchEvent", {"type": "touchEnd", "touchPoints": []})
    finally:
        cdp.detach()


def run_journey(browser, url: str, expected_multi: bool, width: int, height: int, mobile: bool):
    context = browser.new_context(
        viewport={"width": width, "height": height},
        is_mobile=mobile,
        has_touch=mobile,
        device_scale_factor=1,
    )
    page = context.new_page()
    page_errors: list[str] = []
    page.on("pageerror", lambda error: page_errors.append(str(error)))
    response = page.goto(url, wait_until="domcontentloaded", timeout=45_000)
    page.wait_for_selector(".mad4b-extra-cards-carousel", state="attached", timeout=25_000)
    gallery = page.locator(".mad4b-extra-cards-carousel").first
    gallery.evaluate("el => el.scrollIntoView({block: 'center'})")
    page.wait_for_timeout(1_500)
    snapshot = gallery.evaluate(
        """el => {
          const swiperEl = el.querySelector('.swiper');
          const swiper = swiperEl && swiperEl.swiper;
          return {
            originalCards: el.querySelectorAll('.jet-listing-grid__item:not(.slick-cloned)').length,
            clones: el.querySelectorAll('.slick-cloned, .swiper-slide-duplicate').length,
            sliderInstances: el.querySelectorAll('.swiper.swiper-initialized').length,
            swiperReady: Boolean(swiper),
            slidesPerView: swiper ? swiper.params.slidesPerView : null,
            activeIndex: swiper ? swiper.activeIndex : null
          };
        }"""
    )

    result = {
        "url": url,
        "viewport": {"width": width, "height": height, "mobile": mobile, "has_touch": mobile},
        "http": response.status if response else None,
        "gallery": snapshot,
        "popup": {},
        "carousel_navigation": "not_applicable",
        "touch_swipe": "not_applicable",
        "page_errors": page_errors,
        "pass": False,
    }

    if expected_multi:
        assert snapshot["originalCards"] >= 2, f"Expected >=2 original cards, got {snapshot}"
        assert snapshot["clones"] == 0, f"Unexpected cloned card(s): {snapshot}"
        assert snapshot["swiperReady"], f"Swiper is not initialized: {snapshot}"
        if mobile:
            assert snapshot["slidesPerView"] == 1, f"Mobile breakpoint did not select one slide: {snapshot}"
            next_button = gallery.locator(".next-arrow").first
            previous_button = gallery.locator(".prev-arrow").first
            assert next_button.is_visible(), "Mobile next arrow is not visible"
            assert previous_button.is_visible(), "Mobile previous arrow is not visible"

            assert active_index(page) == 0
            next_button.click()
            page.wait_for_function(
                "document.querySelector('.mad4b-extra-cards-carousel .swiper').swiper.activeIndex === 1",
                timeout=5_000,
            )
            previous_button.click()
            page.wait_for_function(
                "document.querySelector('.mad4b-extra-cards-carousel .swiper').swiper.activeIndex === 0",
                timeout=5_000,
            )
            result["carousel_navigation"] = "PASS (0→1→0)"

            dispatch_touch_swipe(page, "next")
            page.wait_for_function(
                "document.querySelector('.mad4b-extra-cards-carousel .swiper').swiper.activeIndex === 1",
                timeout=5_000,
            )
            previous_button.click()
            page.wait_for_function(
                "document.querySelector('.mad4b-extra-cards-carousel .swiper').swiper.activeIndex === 0",
                timeout=5_000,
            )
            result["touch_swipe"] = "PASS (touch 0→1; arrow reset to 0; Chromium CDP touch events)"

    trigger = page.locator("a#single_tour_gellery_button")
    assert trigger.count() == 1, "Expected exactly one All Photos trigger"
    modal = page.locator(".elementor-popup-modal")
    trigger.click(timeout=15_000)
    page.wait_for_selector(".elementor-popup-modal", state="visible", timeout=15_000)
    result["popup"]["opened"] = modal.is_visible()

    close = modal.locator("a[aria-label='Close'], .dialog-close-button").first
    assert close.is_visible(), "Popup close control is not visible"
    close.click()
    page.wait_for_selector(".elementor-popup-modal", state="hidden", timeout=10_000)
    result["popup"]["closed"] = not modal.is_visible()

    trigger.click(timeout=15_000)
    page.wait_for_selector(".elementor-popup-modal", state="visible", timeout=15_000)
    result["popup"]["reopened"] = modal.is_visible()
    close = modal.locator("a[aria-label='Close'], .dialog-close-button").first
    close.click()
    page.wait_for_selector(".elementor-popup-modal", state="hidden", timeout=10_000)
    result["popup"]["finally_closed"] = not modal.is_visible()

    result["pass"] = (
        result["http"] == 200
        and result["popup"].get("opened") is True
        and result["popup"].get("closed") is True
        and result["popup"].get("reopened") is True
        and result["popup"].get("finally_closed") is True
        and (not expected_multi or snapshot["originalCards"] >= 2)
        and (not expected_multi or snapshot["clones"] == 0)
        and (not expected_multi or not mobile or result["carousel_navigation"].startswith("PASS"))
        and (not expected_multi or not mobile or result["touch_swipe"].startswith("PASS"))
        and not page_errors
    )
    context.close()
    return result


results = []
with sync_playwright() as playwright:
    browser = playwright.chromium.launch(headless=True, args=["--no-sandbox"])
    for viewport_width, viewport_height, mobile in VIEWPORTS:
        results.append(
            run_journey(
                browser,
                SINGLE_CARD_URL,
                expected_multi=False,
                width=viewport_width,
                height=viewport_height,
                mobile=mobile,
            )
        )
        results.append(
            run_journey(
                browser,
                MULTI_CARD_URL,
                expected_multi=True,
                width=viewport_width,
                height=viewport_height,
                mobile=mobile,
            )
        )
    browser.close()

summary = {"pass": all(result["pass"] for result in results), "results": results}
RESULT_PATH.parent.mkdir(parents=True, exist_ok=True)
RESULT_PATH.write_text(json.dumps(summary, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
print(json.dumps(summary, ensure_ascii=False))
raise SystemExit(0 if summary["pass"] else 1)
