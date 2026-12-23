# pip install aiogram aiohttp
import asyncio, os, sqlite3, time
import aiohttp
from aiogram import Bot, Dispatcher, F
from aiogram.filters import Command, CommandObject
from aiogram.types import InlineKeyboardButton as Btn, InlineKeyboardMarkup as Kb, Message

API, KEY = "__API__", os.environ["TUSHDI_KEY"]
bot, dp = Bot(os.environ["BOT_TOKEN"]), Dispatcher()
db = sqlite3.connect("balans.db")
db.execute("CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, balans INTEGER DEFAULT 0)")
db.execute("CREATE TABLE IF NOT EXISTS done(invoice INTEGER PRIMARY KEY)")

async def tushdi(action, data=None):
    async with aiohttp.ClientSession(headers={"X-Api-Key": KEY}) as s:
        async with s.request("POST" if data else "GET", f"{API}?a={action}", json=data) as r:
            return await r.json()

# /toldir 50000
@dp.message(Command("toldir"))
async def toldir(m: Message, command: CommandObject):
    if not (command.args or "").isdigit():
        return await m.answer("Masalan: /toldir 50000")
    r = await tushdi("create", {"amount": int(command.args), "title": "Balans to'ldirish",
                                "order_id": f"{m.from_user.id}-{int(time.time())}"})
    if "telegram_url" not in r:
        return await m.answer(r.get("message", "Hozir to'lov ochilmadi"))
    await m.answer(f"{int(command.args)} so'm", reply_markup=Kb(inline_keyboard=[[Btn(text="💳 To'lash", url=r["telegram_url"])]]))

# Tushgan to'lovlarni har 5 soniyada tekshiradi, webhook kerak emas
async def kuzat():
    while True:
        try:
            for p in (await tushdi("paid")).get("items", []):
                uid = int(p["order_id"].split("-")[0])
                with db:  # bitta to'lov faqat bir marta yoziladi
                    if not db.execute("INSERT OR IGNORE INTO done VALUES(?)", (p["invoice_id"],)).rowcount:
                        continue
                    db.execute("INSERT OR IGNORE INTO users(id) VALUES(?)", (uid,))
                    db.execute("UPDATE users SET balans=balans+? WHERE id=?", (p["paid_amount"], uid))
                await bot.send_message(uid, f"✅ Balansingizga {p['paid_amount']} so'm qo'shildi")
        except Exception as e:
            print("xato:", e)
        await asyncio.sleep(5)

async def main():
    asyncio.create_task(kuzat())
    await dp.start_polling(bot)

if __name__ == "__main__":
    asyncio.run(main())
