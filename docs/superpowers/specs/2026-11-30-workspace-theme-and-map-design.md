# SchedFlow theme and floor plan design

**Status** · Approved with the charcoal Dark palette revision

The workspace gets an icon-only light and dark toggle and a floor plan whose walls, stairs, and doors read clearly over the canvas. Both themes use the same building artwork and room geometry. The login preview’s translucent interiors and gold room accent guide the artwork. Dark mode uses a charcoal canvas with muted gray dots and off-white linework. Light mode uses a pale sage dotted canvas.

## Theme control

```text
Desktop footer
[ Log in / Registrar ] [ About SchedFlow ] [ ☾ ]     [ Editor tools ]     [ Term ]

Phone footer
[ Log in / Registrar ] [ About SchedFlow ] [ ☾ ]
[                         Term               ]
```

- Put one moon or sun button immediately after **About SchedFlow**, with the existing control height and a minimum 44 × 44 px target. Keep the account and term controls available at narrow widths through the existing footer wrapping.
- The moon switches to Dark. The sun switches to Light. Use a native button with the accessible action name **Switch to dark mode** or **Switch to light mode** and offer the same hint on hover. Keep focus on the button after activation.
- Follow the device preference on first use and until the visitor chooses a theme. Save the explicit choice in the browser. Apply it on reload, between the map and Welcome, and across sign-in and sign-out. If browser storage is unavailable, let the visitor switch for the current page session. Theme changes preserve selections, open panels, drafts, and pan and zoom.

## Palette

Use Manrope at the workspace’s existing sizes. Use matte surfaces and quiet borders so the floor plan carries the visual weight. Keep text and icons opaque even over translucent room fills.

| Role | Light | Dark |
| --- | --- | --- |
| Canvas base | `#F1F6EF` | `#151617` |
| Panel and dialog surface | `#FFFFFF` | `#242526` |
| Raised and secondary surface | `#E8F0E7` | `#2C2F2D` |
| Primary text | `#103F2E` | `#ECEFED` |
| Divider | `#B7CBBE` | `#575D59` |
| Selected room border | `#8A5A10` | `#F3C64E` |

Use the palette across the map and workspace chrome, Class and Reserved Schedule, both Schedule Builders, Weekly schedule, card catalogs and details, Class Builder, faculty panels, login, Finalize, Publish review, forms, and their loading, empty, warning, error, and disabled states. Welcome and the offline reconnect page follow the same preference. Carry the effective theme to native controls and in-page browser chrome where supported. The installed app’s static launch colors use the existing brand palette.

Keep internal bookings green and external bookings blue. Keep removals and errors red, cautions amber, and build and save feedback green. Pair status colors with existing labels, borders, or icons. Use `#285DAD` in Light and `#B5D4FF` in Dark for keyboard focus so it remains distinct on a selected gold room. Check actual contrast over the composited map and across the grid, forms, and status panels.

## Floor artwork and room states

Preserve both 1,536 × 1,024 floor-plan canvases and their room IDs, hit areas, and label placement. Tint the wall and stair linework with `#294C3D` in Light and `#D9DDDB` in Dark. Leave the space outside the building transparent and use a faint interior wash in both themes. The dots show through corridors, stairs, and rooms. Keep door openings visible and service areas unlabelled and noninteractive.

| Room state | Treatment |
| --- | --- |
| Default | Flat translucent green fill at approximately 14% in Light. Use a gray-sage fill at approximately 11% in Dark. Give selectable rooms a thin inset border. |
| Hover | Increase the fill and border contrast on pointer hover. |
| Selected | Use a translucent `#F3C64E` fill at approximately 26% and a stronger solid border in the theme’s selection color. Preserve the pressed state for assistive technology. |
| Keyboard focus | Draw a distinct focus ring above the room border, including on a selected room. |

On desktop the map sits behind the floating workspace. On phones the room labels remain readable behind the viewing panels. Switching themes recolors the artwork and controls in place. The viewport and scheduling layout stay stable. A room click, tap, Enter, or Space continues to open Weekly schedule. Fit Center, floor switching, pinch, and pan keep their existing behavior.

Dimming the whole floor image would dim the walls and labels along with the interiors. Separate linework, interior wash, and interactive fills give each layer the contrast it needs.
