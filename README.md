# Eneba
Internship assignment
A note on the live app: the API runs on a free tier that goes to sleep when idle, so the first load can take up to a minute.

What I built: a marketplace with React (TypeScript), a PHP REST API and a PostgreSQL database on Neon. It has registration and login, a product page that compares offers from several sellers, a cart, a simulated checkout that delivers the digital key, order history, and a homepage assembled from blocks that each load from their own backend endpoint (banners, best sellers, deals).

Scope decisions: I chose to go deeper on the offers model, checkout and authentication rather than cover every item. Not done: a dedicated store page with platform and price filters in the UI, typo-tolerant search, a seller dashboard, and real payments. The README explains these choices and the architecture.

I used an AI assistant throughout, and the chat history shows how: planning, code, debugging and deployment. I can explain any part of the code.
