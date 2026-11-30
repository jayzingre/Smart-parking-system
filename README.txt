SmartPark updated build

Key changes:
- Find Parking results are vertical scrolling cards, not a horizontal slider.
- More than 5 nearby real mapped places can be browsed by scrolling.
- Place cards attempt to load real photos from Wikimedia Commons; Google Places photos require a Google Places API key.
- Use My Current Location shows a loading state, reverse-geocodes the location, and fills the search bar with Area/City/State when available.
- Book a Slot no longer shows STEP 1/2/3-6 labels or the parking-location dropdown.
- The selected destination remains visible and the nearest registered SmartPark parking is selected automatically.
- Live availability and slots continue to come from MySQL and time-overlap checks prevent double booking.


SMARTPARK AI
-------------
The site includes a floating SmartPark AI assistant on the website pages. It has a local fallback and can answer general questions when a Gemini API key is configured. Add your key to config/ai.php as GEMINI_API_KEY. The key remains server-side.

Selected location cards on Book a Slot show a short destination description and attempt to load a real Wikimedia Commons image for the selected place.
